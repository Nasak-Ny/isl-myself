<?php

namespace App\Livewire;

use App\Models\Food;
use App\Models\FoodServing;
use App\Models\SavedFoodPortion;
use App\Models\User;
use App\Support\FoodCatalog;
use App\Support\FoodNutritionCalculator;
use Flux\Flux;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

/**
 * @phpstan-import-type Calculation from FoodNutritionCalculator
 *
 * @property-read SavedFoodPortion|null $editingItem
 * @property-read Food|null $selectedFood
 * @property-read FoodServing|null $selectedServing
 * @property-read bool $sourceChanged
 */
abstract class FoodPortionPage extends Component
{
    use PicksFood, WithoutUrlPagination, WithPagination;

    protected const string EDITOR_MODAL = '';

    protected const string EDITOR_STEP = '';

    /** @var array<string, mixed> */
    public array $draft = [];

    /** @var array{mode: 'name'|'details', property: 'draft', values: array<string, mixed>}|array{mode: 'item', id: int|null, values: array<string, mixed>}|null */
    #[Locked]
    public ?array $editorBaseline = null;

    public function addItem(): void
    {
        $this->openItemEditor(null);
    }

    public function editItem(int $id): void
    {
        $this->openItemEditor($this->item($id));
    }

    private function openItemEditor(?SavedFoodPortion $item): void
    {
        $this->requireClosedEditor();
        $this->authorizeItemEdit();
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
    public function editingItem(): ?SavedFoodPortion
    {
        return isset($this->editorBaseline['id']) ? $this->findPortion($this->editorBaseline['id']) : null;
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

    public function closeForm(): void
    {
        $this->owner();
        $this->editorBaseline = $this->selection = null;
        $this->choosingFood = false;
        $this->resetValidation();
        unset($this->editingItem);
        $this->refreshFoodSelection();
        Flux::modal(static::EDITOR_MODAL)->close();
    }

    protected function showEditor(): void
    {
        $this->resetValidation();
        Flux::modal(static::EDITOR_MODAL)->show();
    }

    private function refreshEditorStep(): void
    {
        $this->resetValidation();
        $this->refreshFoodSelection();
        $this->dispatch(static::EDITOR_STEP);
    }

    private function item(int $id): SavedFoodPortion
    {
        $item = $this->findPortion($id);
        abort_if($item === null, 404);

        return $item;
    }

    protected function requireClosedEditor(): void
    {
        $this->owner();
        abort_if($this->editorBaseline !== null, 409);
    }

    private function requireItemEditor(): void
    {
        $this->owner();
        $this->authorizeItemEdit();
        abort_unless(($this->editorBaseline['mode'] ?? null) === 'item', 404);
    }

    abstract protected function authorizeItemEdit(): void;

    abstract protected function findPortion(int $id): ?SavedFoodPortion;

    abstract protected function owner(): User;
}
