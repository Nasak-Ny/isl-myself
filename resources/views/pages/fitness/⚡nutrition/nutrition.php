<?php

use App\Actions\ManageFoodDiaryEntry;
use App\Livewire\FoodDiaryPage;
use App\Models\Food;
use App\Models\FoodDiaryEntry;
use App\Models\FoodServing;
use App\Models\NutritionTarget;
use App\Models\User;
use App\Support\FeatureRegistry;
use App\Support\FoodCatalog;
use App\Support\FoodDiaryTotals;
use App\Support\FoodNutritionCalculator;
use App\Support\NutritionTargetComparison;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

new #[Title('Food Diary')] class extends FoodDiaryPage
{
    use WithoutUrlPagination, WithPagination;

    private const FILTERS = ['search' => '', 'category' => '', 'source' => 'all'];

    #[Locked]
    public string $diaryDate;

    #[Locked]
    public bool $openShortcut = false;

    public array $filterInput = self::FILTERS;

    #[Locked]
    public array $filters = self::FILTERS;

    #[Locked]
    public bool $filtersPending = false;

    private bool $checkedFilters = false;

    public mixed $quantityUnit = '';

    #[Locked]
    public bool $choosingFood = false;

    #[Locked]
    public ?array $selection = null;

    public function mount(): void
    {
        parent::mount();
        $this->diaryDate = $this->today;
        $requestedDate = request()->query('date');
        if ($requestedDate === null) {
            $this->openShortcut = request()->query('action') === 'log'
                && Gate::allows('create', FoodDiaryEntry::class)
                && $this->showsFoodDiary($this->owner());

            return;
        }

        $owner = $this->owner();
        try {
            $date = app(ManageFoodDiaryEntry::class)->validateDate($owner, $requestedDate, allowExistingDate: true);
            if ($date > $this->today && ! $owner->foodDiaryEntries()->where('diary_date', $date)->exists()) {
                $this->addError('diaryDate', __('Choose today or an earlier date.'));

                return;
            }

            $this->diaryDate = $date;
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->errors());
        }
    }

    public function chooseDate(mixed $date, ManageFoodDiaryEntry $action): void
    {
        $owner = $this->owner();
        abort_if($this->editorBaseline !== null || $this->pendingRemoval !== null, 409);
        $this->diaryDate = $action->validateDate($owner, $date);
        $this->resetValidation('diaryDate');
        foreach (array_keys(FoodDiaryEntry::MEALS) as $meal) {
            $this->resetPage($meal.'Page');
        }
        unset($this->totals, $this->meals, $this->applicableTarget, $this->targetComparisons);
    }

    public function moveDay(int $direction, ManageFoodDiaryEntry $action): void
    {
        abort_unless(in_array($direction, [-1, 1], true), 404);
        $date = CarbonImmutable::parse($this->diaryDate)->addDays($direction)->toDateString();
        $this->chooseDate($date, $action);
    }

    public function goToToday(ManageFoodDiaryEntry $action): void
    {
        $this->chooseDate($this->today, $action);
    }

    #[Computed]
    public function totals(): array
    {
        return FoodDiaryTotals::forDay($this->owner()->foodDiaryEntries()->where('diary_date', $this->diaryDate)->getQuery());
    }

    #[Computed]
    public function applicableTarget(): ?NutritionTarget
    {
        return $this->owner()->nutritionTargets()->getQuery()->effectiveOn($this->diaryDate)->first();
    }

    #[Computed]
    public function targetComparisons(): array
    {
        return NutritionTargetComparison::forDay($this->totals['day'], $this->applicableTarget);
    }

    #[Computed]
    public function meals(): array
    {
        $owner = $this->owner();
        $meals = [];
        foreach (array_keys(FoodDiaryEntry::MEALS) as $meal) {
            $meals[$meal] = $owner->foodDiaryEntries()
                ->where('diary_date', $this->diaryDate)->where('meal_type', $meal)
                ->withSharedImage()
                ->orderBy('id')->paginate(10, pageName: $meal.'Page');
        }

        return $meals;
    }

    public function addFood(string $meal): void
    {
        $this->openFoodPicker($meal);
    }

    public function startQuickLog(): void
    {
        $owner = $this->owner();
        if (! $this->openShortcut) {
            return;
        }
        $this->openShortcut = false;
        if ($this->editorBaseline !== null || $this->pendingRemoval !== null || $this->diaryDate !== $this->today
            || ! $this->showsFoodDiary($owner)) {
            return;
        }

        $this->openFoodPicker(null);
    }

    private function showsFoodDiary(User $owner): bool
    {
        return isset(app(FeatureRegistry::class)->visibleTo($owner)[FeatureRegistry::FOOD_DIARY]);
    }

    private function openFoodPicker(?string $meal): void
    {
        $owner = $this->owner();
        Gate::authorize('create', FoodDiaryEntry::class);
        app(ManageFoodDiaryEntry::class)->validateDate($owner, $this->diaryDate);
        abort_unless($meal === null || isset(FoodDiaryEntry::MEALS[$meal]), 404);
        $this->resetFilters();
        $this->selection = null;
        $this->quantityUnit = '';
        $this->choosingFood = true;
        $this->draft = ['quantity' => '', 'meal_type' => $meal ?? '', 'notes' => null];
        $this->refreshPreview();
        $this->openEditor(['token' => (string) Str::uuid()], $this->diaryDate);
    }

    public function updatedFilterInput(): void
    {
        $this->owner();
        if ($this->checkedFilters) {
            return;
        }

        $this->checkedFilters = true;
        $this->filtersPending = true;
        $fields = $this->validate([
            'filterInput' => ['required', 'array:search,category,source'],
            'filterInput.search' => ['nullable', 'string', 'max:120'],
            'filterInput.category' => ['nullable', 'string', Rule::in(array_keys(FoodCatalog::CATEGORIES))],
            'filterInput.source' => ['required', 'string', Rule::in(array_keys(FoodCatalog::ACTIVE_SOURCES))],
        ], attributes: [
            'filterInput' => __('Filters'), 'filterInput.search' => __('Search foods and brands'),
            'filterInput.category' => __('Category'), 'filterInput.source' => __('Catalog'),
        ])['filterInput'];

        $filters = ['search' => trim($fields['search'] ?? ''), 'category' => $fields['category'] ?? '', 'source' => $fields['source']];
        $this->filtersPending = false;
        if ($filters !== $this->filters) {
            $this->filters = $filters;
            $this->resetPage('foodsPage');
            unset($this->pickerFoods);
        }
    }

    public function resetFilters(): void
    {
        $this->owner();
        $this->filterInput = $this->filters = self::FILTERS;
        $this->filtersPending = false;
        $this->resetValidation(['filterInput', 'filterInput.*']);
        $this->resetPage('foodsPage');
        unset($this->pickerFoods);
    }

    /** @return LengthAwarePaginator<int, Food> */
    #[Computed]
    public function pickerFoods(): LengthAwarePaginator
    {
        return FoodCatalog::browse($this->owner(), $this->filters, app()->getLocale())
            ->paginate(8, FoodCatalog::BROWSE_COLUMNS, 'foodsPage');
    }

    public function selectFood(int $id, ManageFoodDiaryEntry $action): void
    {
        $owner = $this->owner();
        abort_unless($this->choosingFood && isset($this->editorBaseline['token']), 404);
        $food = $action->activeFood($owner, $id);
        abort_if($food === null, 404);

        if ($this->selection === null || $this->selection['food_id'] !== $food->id) {
            $this->selection = ['food_id' => $food->id, 'food_version' => $food->snapshot(), 'serving_id' => null, 'serving_version' => null];
            $this->draft['quantity'] = FoodCatalog::format($food->reference_amount);
            $this->quantityUnit = $food->reference_unit;
            $this->resetPage('servingsPage');
        }
        $this->choosingFood = false;
        $this->resetValidation();
        $this->refreshPreview();
        $this->dispatch('food-diary-step');
    }

    public function chooseAnotherFood(): void
    {
        $this->owner();
        abort_unless(isset($this->editorBaseline['token']), 404);
        $this->choosingFood = true;
        $this->resetValidation();
        $this->dispatch('food-diary-step');
    }

    #[Computed]
    public function selectedFood(): ?Food
    {
        return $this->selection === null ? null : app(ManageFoodDiaryEntry::class)->activeFood($this->owner(), $this->selection['food_id']);
    }

    #[Computed]
    public function selectedServing(): ?FoodServing
    {
        $food = $this->selectedFood;

        return $food === null || ($this->selection['serving_id'] ?? null) === null
            ? null : app(ManageFoodDiaryEntry::class)->activeServing($this->owner(), $food, $this->selection['serving_id']);
    }

    #[Computed]
    public function sourceChanged(): bool
    {
        return $this->selection === null || $this->selection['food_version'] !== $this->selectedFood?->snapshot()
            || $this->selection['serving_version'] !== $this->selectedServing?->snapshot();
    }

    /** @return LengthAwarePaginator<int, FoodServing>|null */
    #[Computed]
    public function portionOptions(): ?LengthAwarePaginator
    {
        $food = $this->selectedFood;
        if ($food === null) {
            return null;
        }

        $query = FoodServing::query()->readableOn($this->owner(), $food)->whereNull('archived_at')
            ->where('reference_unit', $food->reference_unit);
        if ($food->reference_unit === 'serving') {
            $query->where('reference_amount', $food->reference_amount);
            if ($food->reference_label === null) {
                $query->whereNull('reference_label');
            } else {
                $query->whereRaw('HEX(reference_label) = HEX(?)', [$food->reference_label]);
            }
        }
        if (app()->isLocale('km')) {
            $query->orderByRaw("COALESCE(NULLIF(name_km, ''), name)");
        } else {
            $query->orderBy('name');
        }

        return $query->orderBy('id')->paginate(5, pageName: 'servingsPage');
    }

    public function selectServing(?int $id, ManageFoodDiaryEntry $action): void
    {
        $owner = $this->owner();
        abort_unless($this->selection !== null && isset($this->editorBaseline['token']) && ! $this->choosingFood, 404);
        $food = $this->selectedFood;
        if ($food === null || $food->snapshot() !== $this->selection['food_version']) {
            $this->addError('entry', __('The food or serving changed. Review the current selection before saving.'));

            return;
        }
        $serving = $id === null ? null : $action->activeServing($owner, $food, $id);
        abort_if($id !== null && $serving === null, 404);

        $this->selection['serving_id'] = $serving?->id;
        $this->selection['serving_version'] = $serving?->snapshot();
        $this->draft['quantity'] = $serving === null ? FoodCatalog::format($food->reference_amount) : '1';
        $this->quantityUnit = $serving === null ? $food->reference_unit : 'portion';
        $this->resetValidation();
        $this->refreshPreview();
    }

    public function reviewSources(): void
    {
        $this->owner();
        abort_unless($this->selection !== null && isset($this->editorBaseline['token']) && ! $this->choosingFood, 404);
        $food = $this->selectedFood;
        if ($food === null) {
            $this->chooseAnotherFood();

            return;
        }
        $serving = $this->selectedServing;
        $this->selection['food_version'] = $food->snapshot();
        $this->selection['serving_id'] = $serving?->id;
        $this->selection['serving_version'] = $serving?->snapshot();
        if (! in_array($this->quantityUnit, $this->units($food, $serving), true)) {
            $this->quantityUnit = $serving === null ? $food->reference_unit : 'portion';
            $this->draft['quantity'] = '';
        }
        $this->resetValidation();
        $this->resetPage('servingsPage');
        $this->refreshPreview();
    }

    /** @return list<string> */
    #[Computed]
    public function quantityUnits(): array
    {
        return $this->selectedFood === null ? [] : $this->units($this->selectedFood, $this->selectedServing);
    }

    /** @return list<string> */
    private function units(Food $food, ?FoodServing $serving): array
    {
        if ($serving === null) {
            return [$food->reference_unit];
        }

        return $serving->measure_unit === null ? ['portion'] : ['portion', $serving->measure_unit];
    }

    #[Computed]
    public function preview(): ?array
    {
        if (isset($this->editorBaseline['id'])) {
            return parent::preview();
        }

        $quantity = $this->draft['quantity'] ?? null;
        if (! is_string($quantity)) {
            return null;
        }

        try {
            if ($this->sourceChanged || ! is_string($this->quantityUnit)) {
                return null;
            }

            return FoodNutritionCalculator::calculate($this->selectedFood, $quantity, $this->quantityUnit, $this->selectedServing);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    public function saveEntry(ManageFoodDiaryEntry $action): void
    {
        if (isset($this->editorBaseline['id'])) {
            parent::saveEntry($action);

            return;
        }

        $owner = $this->owner();
        $baseline = $this->editorBaseline;
        abort_if($baseline === null || $this->choosingFood, 404);
        abort_unless($this->selection !== null && is_string($this->quantityUnit), 422);
        $action->create($owner, $baseline['date'], $baseline['token'], $this->selection, $this->quantityUnit, $this->draft);
        $this->finishSave();
    }

    public function closeForm(): void
    {
        parent::closeForm();
        $this->selection = null;
        $this->choosingFood = false;
        $this->refreshPreview();
    }

    private function refreshPreview(): void
    {
        unset($this->selectedFood, $this->selectedServing, $this->sourceChanged, $this->preview, $this->portionOptions, $this->quantityUnits);
    }

    protected function refreshEntries(): void
    {
        unset($this->meals, $this->totals, $this->targetComparisons);
        foreach ($this->meals as $meal => $entries) {
            if ($entries->currentPage() > $entries->lastPage()) {
                $this->setPage($entries->lastPage(), $meal.'Page');
                unset($this->meals);
            }
        }
    }

    /** @return Builder<FoodDiaryEntry> */
    protected function entryQuery(User $owner): Builder
    {
        return parent::entryQuery($owner)->where('diary_date', $this->diaryDate);
    }
};
