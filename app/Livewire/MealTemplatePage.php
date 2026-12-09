<?php

namespace App\Livewire;

use App\Actions\ManageMealTemplate;
use App\Models\Food;
use App\Models\FoodServing;
use App\Models\MealTemplate;
use App\Models\MealTemplateItem;
use App\Models\User;
use App\Support\FoodCatalog;
use App\Support\FoodDiaryTotals;
use App\Support\FoodNutritionCalculator;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

/**
 * @phpstan-import-type Calculation from FoodNutritionCalculator
 * @phpstan-import-type Summary from FoodDiaryTotals
 *
 * @property-read MealTemplate $template
 * @property-read MealTemplateItem|null $editingItem
 * @property-read Food|null $selectedFood
 * @property-read FoodServing|null $selectedServing
 * @property-read bool $sourceChanged
 */
abstract class MealTemplatePage extends Component
{
    use PicksFood, WithoutUrlPagination, WithPagination;

    #[Locked]
    public int $ownerId;

    #[Locked]
    public int $templateId;

    #[Locked]
    public int $revision;

    #[Locked]
    public string $duplicateToken;

    /** @var array<string, mixed> */
    public array $draft = [];

    /** @var array{mode: 'name', property: 'draft', values: array<string, mixed>}|array{mode: 'item', id: int|null, values: array<string, mixed>}|null */
    #[Locked]
    public ?array $editorBaseline = null;

    public function mount(int $templateId): void
    {
        Gate::authorize('viewAny', MealTemplate::class);
        $this->ownerId = Auth::user()->id;
        $this->templateId = $templateId;
        $this->revision = $this->template->revision;
        $this->duplicateToken = (string) Str::uuid();
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    #[Computed]
    public function template(): MealTemplate
    {
        $owner = $this->owner();
        $template = $owner->mealTemplates()->with([
            'items.food' => fn ($query) => $query->readableBy($owner),
            'items.serving' => fn ($query) => $query->where(fn ($scope) => $scope->whereNull('user_id')->orWhere('user_id', $owner->id)),
        ])->findOrFail($this->templateId);
        Gate::authorize('view', $template);

        return $template;
    }

    /** @return Summary */
    #[Computed]
    public function totals(): array
    {
        return FoodDiaryTotals::forItems($this->template->items);
    }

    public function editName(): void
    {
        $this->requireClosedEditor();
        Gate::authorize('update', $this->template);
        $this->draft = ['name' => $this->template->name];
        $this->editorBaseline = ['mode' => 'name', 'property' => 'draft', 'values' => $this->draft];
        $this->showEditor();
    }

    public function addItem(): void
    {
        $this->openItemEditor(null);
    }

    public function editItem(int $id): void
    {
        $this->openItemEditor($this->item($id));
    }

    private function openItemEditor(?MealTemplateItem $item): void
    {
        $this->requireClosedEditor();
        Gate::authorize('update', $this->template);
        $this->resetFilters();
        $this->selection = null;
        $this->quantityUnit = $item->quantity_unit ?? '';
        $this->choosingFood = $item === null;
        $this->draft = ['quantity' => $item === null ? '' : FoodCatalog::format($item->quantity)];
        $this->editorBaseline = [
            'mode' => 'item', 'id' => $item?->id, 'values' => [
                'draft.quantity' => $this->draft['quantity'], 'quantityUnit' => $this->quantityUnit,
                'selection.food_version' => null, 'selection.serving_version' => null,
            ],
        ];
        $this->refreshFoodSelection();
        $this->showEditor();
    }

    #[Computed]
    public function editingItem(): ?MealTemplateItem
    {
        return isset($this->editorBaseline['id']) ? $this->template->items->find($this->editorBaseline['id']) : null;
    }

    public function selectFood(int $id): void
    {
        $this->requireItemEditor();
        abort_unless($this->choosingFood, 404);
        $food = FoodCatalog::activeFood($this->owner(), $id);
        abort_if($food === null, 404);

        $this->selection = ['food_id' => $id, 'food_version' => $food->snapshot(), 'serving_id' => null, 'serving_version' => null];
        $this->draft['quantity'] = FoodCatalog::format($food->reference_amount);
        $this->quantityUnit = $food->reference_unit;
        $this->resetPage('servingsPage');
        $this->choosingFood = false;
        $this->refreshEditorStep();
    }

    public function chooseAnotherFood(): void
    {
        $this->requireItemEditor();
        $this->choosingFood = true;
        $this->refreshEditorStep();
    }

    public function selectServing(?int $id): void
    {
        $this->requireItemEditor();
        abort_unless($this->selection !== null && ! $this->choosingFood, 404);
        $food = $this->selectedFood;
        if ($food === null || $food->snapshot() !== $this->selection['food_version']) {
            $this->addError('entry', __('The food or serving changed. Review the current selection before saving.'));

            return;
        }
        $serving = $id === null ? null : FoodCatalog::activeServing($this->owner(), $food, $id);
        abort_if($id !== null && $serving === null, 404);
        $this->selection['serving_id'] = $serving?->id;
        $this->selection['serving_version'] = $serving?->snapshot();
        $this->draft['quantity'] = $serving === null ? FoodCatalog::format($food->reference_amount) : '1';
        $this->quantityUnit = $serving === null ? $food->reference_unit : 'portion';
        $this->resetValidation();
        $this->refreshFoodSelection();
    }

    public function reviewSources(): void
    {
        $this->requireItemEditor();
        abort_if($this->choosingFood, 404);
        $item = $this->editingItem;
        $foodId = $this->selection === null ? $item?->food_id : $this->selection['food_id'];
        $servingId = $this->selection === null ? $item?->food_serving_id : $this->selection['serving_id'];
        $requiresServing = $this->selection === null ? $item?->serving_snapshot !== null : $servingId !== null;
        $owner = $this->owner();
        $food = $foodId === null ? null : FoodCatalog::activeFood($owner, $foodId);
        $serving = $food === null || $servingId === null ? null : FoodCatalog::activeServing($owner, $food, $servingId);
        if ($food === null || ($requiresServing && $serving === null)) {
            $this->chooseAnotherFood();

            return;
        }

        $this->selection = [
            'food_id' => $food->id, 'food_version' => $food->snapshot(),
            'serving_id' => $serving?->id, 'serving_version' => $serving?->snapshot(),
        ];
        if (! in_array($this->quantityUnit, $this->units($food, $serving), true)) {
            $this->quantityUnit = $serving === null ? $food->reference_unit : 'portion';
            $this->draft['quantity'] = '';
        }
        $this->resetPage('servingsPage');
        $this->refreshEditorStep();
    }

    /** @return Calculation|null */
    #[Computed]
    public function preview(): ?array
    {
        $quantity = $this->draft['quantity'] ?? null;
        if (! is_string($quantity) || ! is_string($this->quantityUnit)) {
            return null;
        }
        try {
            if ($this->selection !== null && ! $this->sourceChanged) {
                return FoodNutritionCalculator::calculate($this->selectedFood, $quantity, $this->quantityUnit, $this->selectedServing);
            }
            if ($this->selection === null && $this->editingItem !== null) {
                $item = $this->editingItem;

                return FoodNutritionCalculator::calculateFromSnapshot($item->food_snapshot, $quantity, $item->quantity_unit, $item->serving_snapshot);
            }
        } catch (InvalidArgumentException) {
            return null;
        }

        return null;
    }

    public function save(ManageMealTemplate $action): void
    {
        $owner = $this->owner();
        $editor = $this->editorBaseline;
        abort_if($editor === null || $this->choosingFood, 404);
        $this->revision = $editor['mode'] === 'name'
            ? $action->rename($owner, $this->templateId, $this->revision, $this->draft['name'] ?? null)
            : $action->saveItem($owner, $this->templateId, $this->revision, $editor['id'], $this->selection, $this->draft['quantity'] ?? null, $this->quantityUnit);
        $this->closeForm();
        $this->saved();
    }

    public function closeForm(): void
    {
        $this->owner();
        $this->editorBaseline = $this->selection = null;
        $this->choosingFood = false;
        $this->resetValidation();
        unset($this->editingItem);
        $this->refreshFoodSelection();
        Flux::modal('meal-template-editor')->close();
    }

    public function reloadTemplate(): void
    {
        unset($this->template, $this->totals);
        $this->revision = $this->template->revision;
        $this->closeForm();
    }

    public function archive(ManageMealTemplate $action): void
    {
        $this->requireClosedEditor();
        $this->revision = $action->setArchived($this->owner(), $this->templateId, $this->revision, true);
        $this->saved();
    }

    public function restore(ManageMealTemplate $action): void
    {
        $this->requireClosedEditor();
        $this->revision = $action->setArchived($this->owner(), $this->templateId, $this->revision, false);
        $this->saved();
    }

    public function duplicate(ManageMealTemplate $action): void
    {
        $this->requireClosedEditor();
        $copy = $action->duplicate($this->owner(), $this->templateId, $this->revision, $this->duplicateToken);
        $this->redirectRoute('fitness.nutrition.templates.show', ['templateId' => $copy->id], navigate: true);
    }

    public function removeItem(int $id, ManageMealTemplate $action): void
    {
        $this->requireClosedEditor();
        $this->revision = $action->removeItem($this->owner(), $this->templateId, $this->revision, $id);
        $this->saved();
    }

    public function moveItem(int $id, string $direction, ManageMealTemplate $action): void
    {
        $this->requireClosedEditor();
        $this->revision = $action->moveItem($this->owner(), $this->templateId, $this->revision, $id, $direction);
        $this->saved();
    }

    public function sortItem(mixed $id, mixed $index, ManageMealTemplate $action): void
    {
        $this->requireClosedEditor();
        $id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $index = filter_var($index, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        abort_if($id === false || $index === false, 404);
        $this->revision = $action->moveItem($this->owner(), $this->templateId, $this->revision, $id, $index);
        $this->saved();
    }

    private function showEditor(): void
    {
        $this->resetValidation();
        Flux::modal('meal-template-editor')->show();
    }

    private function refreshEditorStep(): void
    {
        $this->resetValidation();
        $this->refreshFoodSelection();
        $this->dispatch('meal-template-editor-step');
    }

    private function saved(): void
    {
        $this->resetValidation('template');
        unset($this->template, $this->totals);
        Flux::toast(variant: 'success', text: __('Template saved.'));
    }

    private function item(int $id): MealTemplateItem
    {
        return $this->template->items->findOrFail($id);
    }

    private function requireClosedEditor(): void
    {
        $this->owner();
        abort_if($this->editorBaseline !== null, 409);
    }

    private function requireItemEditor(): void
    {
        $this->owner();
        Gate::authorize('update', $this->template);
        abort_unless(($this->editorBaseline['mode'] ?? null) === 'item', 404);
    }

    protected function owner(): User
    {
        Gate::authorize('viewAny', MealTemplate::class);
        $owner = Auth::user();
        abort_unless($owner->id === $this->ownerId, 403);

        return $owner;
    }
}
