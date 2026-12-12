<?php

use App\Actions\ManageFoodDiaryEntry;
use App\Livewire\FoodDiaryRecipePage;
use App\Models\FoodDiaryEntry;
use App\Models\NutritionTarget;
use App\Models\User;
use App\Support\FeatureRegistry;
use App\Support\FoodCatalog;
use App\Support\FoodDiaryTotals;
use App\Support\FoodNutritionCalculator;
use App\Support\NutritionTargetComparison;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

new #[Title('Food Diary')] class extends FoodDiaryRecipePage
{
    #[Locked]
    public bool $openShortcut = false;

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
        $this->closeDetails();
        unset($this->totals, $this->meals, $this->applicableTarget, $this->targetComparisons, $this->capturableMeals);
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

    #[Computed]
    public function capturableMeals(): array
    {
        return $this->entryQuery($this->owner())->where('entry_type', FoodDiaryEntry::FOOD)
            ->distinct()->pluck('meal_type')->all();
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
        abort_if(isset($this->editorBaseline['templateMode']), 409);
        Gate::authorize('create', FoodDiaryEntry::class);
        app(ManageFoodDiaryEntry::class)->validateDate($owner, $this->diaryDate);
        abort_unless($meal === null || isset(FoodDiaryEntry::MEALS[$meal]), 404);
        $this->resetFilters();
        $this->resetRecipePicker();
        $this->selection = null;
        $this->quantityUnit = '';
        $this->choosingFood = true;
        $this->draft = ['quantity' => '', 'meal_type' => $meal ?? '', 'notes' => null];
        $this->refreshFoodSelection();
        $this->openEditor(['token' => (string) Str::uuid()], $this->diaryDate);
    }

    public function selectFood(int $id): void
    {
        $owner = $this->owner();
        abort_unless($this->choosingFood && $this->pickerTab === 'food' && isset($this->editorBaseline['token']), 404);
        $food = FoodCatalog::activeFood($owner, $id);
        abort_if($food === null, 404);

        if ($this->selection === null || $this->selection['food_id'] !== $food->id) {
            $this->selection = ['food_id' => $food->id, 'food_version' => $food->snapshot(), 'serving_id' => null, 'serving_version' => null];
            $this->draft['quantity'] = FoodCatalog::format($food->reference_amount);
            $this->quantityUnit = $food->reference_unit;
            $this->resetPage('servingsPage');
        }
        $this->choosingFood = false;
        $this->resetValidation();
        $this->refreshFoodSelection();
        $this->dispatch('food-diary-step');
    }

    public function chooseAnotherFood(): void
    {
        $this->owner();
        abort_unless(isset($this->editorBaseline['token']) && $this->pickerTab === 'food', 404);
        $this->choosingFood = true;
        $this->resetValidation();
        $this->dispatch('food-diary-step');
    }

    public function selectServing(?int $id): void
    {
        $owner = $this->owner();
        abort_unless($this->selection !== null && isset($this->editorBaseline['token']) && ! $this->choosingFood, 404);
        $food = $this->selectedFood;
        if ($food === null || $food->snapshot() !== $this->selection['food_version']) {
            $this->addError('entry', __('The food or serving changed. Review the current selection before saving.'));

            return;
        }
        $serving = $id === null ? null : FoodCatalog::activeServing($owner, $food, $id);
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
        $this->refreshFoodSelection();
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
        if ($this->recipeSelection !== null) {
            $this->savePickedRecipe($action);

            return;
        }

        $owner = $this->owner();
        $baseline = $this->editorBaseline;
        abort_if(! isset($baseline['token']) || $this->choosingFood, 404);
        abort_unless($this->selection !== null && is_string($this->quantityUnit), 422);
        $action->create($owner, $baseline['date'], $baseline['token'], $this->selection, $this->quantityUnit, $this->draft);
        $this->finishSave();
    }

    public function closeForm(): void
    {
        parent::closeForm();
        $this->selection = null;
        $this->choosingFood = false;
        $this->resetRecipePicker();
        $this->refreshFoodSelection();
    }

    protected function refreshEntries(): void
    {
        unset($this->meals, $this->totals, $this->targetComparisons, $this->capturableMeals, $this->details);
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
