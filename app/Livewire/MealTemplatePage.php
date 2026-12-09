<?php

namespace App\Livewire;

use App\Actions\ManageMealTemplate;
use App\Models\MealTemplate;
use App\Models\MealTemplateItem;
use App\Models\User;
use App\Support\FoodDiaryTotals;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * @phpstan-import-type Summary from FoodDiaryTotals
 *
 * @property-read MealTemplate $template
 */
abstract class MealTemplatePage extends FoodPortionPage
{
    protected const string EDITOR_MODAL = 'meal-template-editor';

    protected const string EDITOR_STEP = 'meal-template-editor-step';

    #[Locked]
    public int $ownerId;

    #[Locked]
    public int $templateId;

    #[Locked]
    public int $revision;

    #[Locked]
    public string $duplicateToken;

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
        $template = $owner->mealTemplates()->withItemSources($owner)->findOrFail($this->templateId);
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

    public function save(ManageMealTemplate $action): void
    {
        $owner = $this->owner();
        $editor = $this->editorBaseline;
        abort_if($editor === null || $this->choosingFood, 404);
        $this->revision = $editor['mode'] === 'item'
            ? $action->saveItem($owner, $this->templateId, $this->revision, $editor['id'], $this->selection, $this->draft['quantity'] ?? null, $this->quantityUnit)
            : $action->rename($owner, $this->templateId, $this->revision, $this->draft['name'] ?? null);
        $this->closeForm();
        $this->saved();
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

    private function saved(): void
    {
        $this->resetValidation('template');
        unset($this->template, $this->totals);
        Flux::toast(variant: 'success', text: __('Template saved.'));
    }

    protected function authorizeItemEdit(): void
    {
        Gate::authorize('update', $this->template);
    }

    protected function findPortion(int $id): ?MealTemplateItem
    {
        return $this->template->items->find($id);
    }

    protected function owner(): User
    {
        Gate::authorize('viewAny', MealTemplate::class);
        $owner = Auth::user();
        abort_unless($owner->id === $this->ownerId, 403);

        return $owner;
    }
}
