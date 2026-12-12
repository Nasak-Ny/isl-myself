<?php

namespace App\Livewire;

use App\Actions\ManageFoodDiaryEntry;
use App\Actions\ManageMealTemplate;
use App\Models\FoodDiaryEntry;
use App\Models\MealTemplate;
use App\Support\FoodCatalog;
use App\Support\FoodNutritionCalculator;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

/**
 * @phpstan-import-type Calculation from FoodNutritionCalculator
 *
 * @property-read MealTemplate|null $selectedTemplate
 */
abstract class FoodDiaryTemplatePage extends FoodDiaryPage
{
    use WithoutUrlPagination, WithPagination;

    #[Locked]
    public string $diaryDate;

    /** @var list<array{id: int, snapshot: string}> */
    #[Locked]
    public array $captureSelection = [];

    /** @var array<int, mixed> */
    public array $templateQuantities = [];

    public mixed $templateSearch = '';

    #[Locked]
    public string $appliedTemplateSearch = '';

    public function openTemplateCapture(string $meal): void
    {
        Gate::authorize('create', MealTemplate::class);
        $this->startTemplateEditor($meal, 'capture', allowExistingDate: true);
        $this->resetPage('templateEntriesPage');
    }

    public function openTemplatePicker(string $meal): void
    {
        Gate::authorize('viewAny', MealTemplate::class);
        Gate::authorize('create', FoodDiaryEntry::class);
        $this->startTemplateEditor($meal, 'log');
        $this->resetPage('diaryTemplatesPage');
    }

    private function startTemplateEditor(string $meal, string $mode, bool $allowExistingDate = false): void
    {
        $owner = $this->owner();
        abort_if($this->editorBaseline !== null || $this->pendingRemoval !== null, 409);
        abort_unless(isset(FoodDiaryEntry::MEALS[$meal]), 404);
        app(ManageFoodDiaryEntry::class)->validateDate($owner, $this->diaryDate, $allowExistingDate);

        $this->draft = $mode === 'capture' ? ['name' => ''] : [];
        $this->openEditor(['templateMode' => $mode, 'meal' => $meal, 'templateToken' => (string) Str::uuid()], $this->diaryDate);
        $this->editorBaseline['property'] = null;
        $this->editorBaseline['values'] = $mode === 'capture' ? ['draft.name' => '', 'captureSelection' => []] : [];
    }

    /** @return LengthAwarePaginator<int, FoodDiaryEntry> */
    #[Computed]
    public function capturableEntries(): LengthAwarePaginator
    {
        $baseline = $this->templateEditor('capture');

        return $this->owner()->foodDiaryEntries()->where('entry_type', FoodDiaryEntry::FOOD)
            ->where('diary_date', $baseline['date'])->where('meal_type', $baseline['meal'])
            ->orderBy('id')->paginate(8, pageName: 'templateEntriesPage');
    }

    public function setTemplateEntry(int $id, string $snapshot, bool $checked): void
    {
        $baseline = $this->templateEditor('capture');
        $this->resetValidation('templateEntries');
        foreach ($this->captureSelection as $index => $selection) {
            if ($selection['id'] === $id) {
                if (! $checked) {
                    array_splice($this->captureSelection, $index, 1);
                }

                return;
            }
        }
        if (! $checked) {
            return;
        }

        $entry = $this->owner()->foodDiaryEntries()->where('entry_type', FoodDiaryEntry::FOOD)
            ->where('diary_date', $baseline['date'])->where('meal_type', $baseline['meal'])->findOrFail($id);
        if ($entry->snapshot() !== $snapshot) {
            $this->addError('templateEntries', __('The meal changed. Reopen the form and select the entries again.'));

            return;
        }
        if (count($this->captureSelection) >= MealTemplate::MAX_ITEMS) {
            $this->addError('templateEntries', __('Select between 1 and :count diary entries.', ['count' => MealTemplate::MAX_ITEMS]));

            return;
        }
        $this->captureSelection[] = ['id' => $entry->id, 'snapshot' => $snapshot];
    }

    public function saveMealTemplate(ManageMealTemplate $action): void
    {
        $baseline = $this->templateEditor('capture');
        $action->captureMeal(
            $this->owner(), $baseline['date'], $baseline['meal'], $this->draft['name'] ?? null,
            $baseline['templateToken'], array_column($this->captureSelection, 'snapshot', 'id'),
        );
        $this->closeForm();
        Flux::toast(variant: 'success', text: __('Meal template saved.'));
    }

    public function updatedTemplateSearch(): void
    {
        $this->templateEditor('log');
        $this->appliedTemplateSearch = trim($this->validate(['templateSearch' => ['nullable', 'string', 'max:120']])['templateSearch'] ?? '');
        $this->resetPage('diaryTemplatesPage');
        unset($this->activeTemplates);
    }

    /** @return LengthAwarePaginator<int, MealTemplate> */
    #[Computed]
    public function activeTemplates(): LengthAwarePaginator
    {
        $this->templateEditor('log');
        $query = $this->owner()->mealTemplates()->whereNull('archived_at')->withCount('items');
        if ($this->appliedTemplateSearch !== '') {
            $needle = '%'.strtr($this->appliedTemplateSearch, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [mb_strtolower($needle)]);
        }

        return $query->orderBy('name')->orderBy('id')->paginate(8, pageName: 'diaryTemplatesPage');
    }

    public function chooseTemplate(int $id): void
    {
        $baseline = $this->templateEditor('log');
        abort_if(isset($baseline['templateId']), 409);
        $template = $this->owner()->mealTemplates()->whereNull('archived_at')->with('items')->findOrFail($id);
        Gate::authorize('view', $template);
        $values = [];
        foreach ($template->items as $item) {
            $this->templateQuantities[$item->id] = FoodCatalog::format($item->quantity);
            $values['templateQuantities.'.$item->id] = $this->templateQuantities[$item->id];
        }
        $this->editorBaseline = [...$baseline, 'templateId' => $id, 'revision' => $template->revision, 'values' => $values];
        unset($this->selectedTemplate, $this->templatePreviews);
        $this->resetValidation();
        $this->dispatch('food-diary-step');
    }

    public function backToTemplatePicker(): void
    {
        $baseline = $this->templateEditor('log');
        unset($baseline['templateId'], $baseline['revision']);
        $this->editorBaseline = [...$baseline, 'values' => [], 'templateToken' => (string) Str::uuid()];
        $this->templateQuantities = [];
        unset($this->selectedTemplate, $this->templatePreviews);
        $this->resetValidation();
        $this->dispatch('food-diary-step');
    }

    #[Computed]
    public function selectedTemplate(): ?MealTemplate
    {
        $baseline = $this->templateEditor('log');
        $owner = $this->owner();
        if (! isset($baseline['templateId'])) {
            return null;
        }
        $template = $owner->mealTemplates()->withItemSources($owner)->whereKey($baseline['templateId'])->first();
        if ($template !== null) {
            Gate::authorize('view', $template);
        }

        return $template;
    }

    /** @return array<int, Calculation|null> */
    #[Computed]
    public function templatePreviews(): array
    {
        $previews = [];
        foreach ($this->selectedTemplate->items ?? [] as $item) {
            $quantity = $this->templateQuantities[$item->id] ?? null;
            $previews[$item->id] = null;
            if (! is_string($quantity)) {
                continue;
            }

            try {
                $previews[$item->id] = FoodNutritionCalculator::calculateFromSnapshot(
                    $item->food_snapshot, $quantity, $item->quantity_unit, $item->serving_snapshot,
                );
            } catch (InvalidArgumentException) {
                continue;
            }
        }

        return $previews;
    }

    public function logMealTemplate(ManageFoodDiaryEntry $action): void
    {
        $baseline = $this->templateEditor('log');
        abort_unless(isset($baseline['templateId'], $baseline['revision']), 404);
        $action->logTemplate(
            $this->owner(), $baseline['date'], $baseline['meal'], $baseline['templateId'],
            $baseline['revision'], $baseline['templateToken'], $this->templateQuantities,
        );
        $this->closeForm();
        $this->refreshEntries();
        Flux::toast(variant: 'success', text: __('Meal template logged.'));
    }

    public function closeForm(): void
    {
        if (isset($this->editorBaseline['templateMode'])) {
            $this->draft = [];
        }
        parent::closeForm();
        $this->reset(['captureSelection', 'templateQuantities', 'templateSearch', 'appliedTemplateSearch']);
        unset($this->capturableEntries, $this->activeTemplates, $this->selectedTemplate, $this->templatePreviews);
    }

    /** @return array<string, mixed> */
    private function templateEditor(string $mode): array
    {
        $this->owner();
        $baseline = $this->editorBaseline;
        abort_unless(($baseline['templateMode'] ?? null) === $mode, 404);

        return $baseline;
    }
}
