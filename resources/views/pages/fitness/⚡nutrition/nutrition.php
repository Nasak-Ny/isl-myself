<?php

use App\Actions\ManageFoodDiaryEntry;
use App\Models\Food;
use App\Models\FoodDiaryEntry;
use App\Models\FoodServing;
use App\Models\User;
use App\Support\FoodCatalog;
use App\Support\FoodDiaryTotals;
use App\Support\FoodNutritionCalculator;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

new #[Title('Food Diary')] class extends Component
{
    use WithoutUrlPagination, WithPagination;

    private const FILTERS = ['search' => '', 'category' => '', 'source' => 'all'];

    #[Locked]
    public int $ownerId;

    #[Locked]
    public string $diaryDate;

    public array $filterInput = self::FILTERS;

    #[Locked]
    public array $filters = self::FILTERS;

    #[Locked]
    public bool $filtersPending = false;

    private bool $checkedFilters = false;

    public array $draft = [];

    public mixed $quantityUnit = '';

    #[Locked]
    public ?array $editorBaseline = null;

    #[Locked]
    public bool $choosingFood = false;

    #[Locked]
    public ?array $selection = null;

    #[Locked]
    public ?array $pendingRemoval = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', FoodDiaryEntry::class);
        $this->ownerId = Auth::id();
        $this->diaryDate = $this->today;
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    #[Computed]
    public function today(): string
    {
        return $this->owner()->preferences->localDate()->toDateString();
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
        unset($this->totals, $this->meals);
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
    public function meals(): array
    {
        $owner = $this->owner();
        $meals = [];
        foreach (array_keys(FoodDiaryEntry::MEALS) as $meal) {
            $meals[$meal] = $owner->foodDiaryEntries()
                ->where('diary_date', $this->diaryDate)->where('meal_type', $meal)
                ->with(['food' => fn ($foods) => $foods->whereNull('user_id')->whereNull('archived_at')])
                ->orderBy('id')->paginate(10, pageName: $meal.'Page');
        }

        return $meals;
    }

    public function addFood(string $meal): void
    {
        $owner = $this->owner();
        Gate::authorize('create', FoodDiaryEntry::class);
        app(ManageFoodDiaryEntry::class)->validateDate($owner, $this->diaryDate);
        abort_unless(isset(FoodDiaryEntry::MEALS[$meal]), 404);
        $this->resetFilters();
        $this->selection = null;
        $this->quantityUnit = '';
        $this->choosingFood = true;
        $this->draft = ['quantity' => '', 'meal_type' => $meal, 'notes' => null];
        $this->openEditor(['token' => (string) Str::uuid()]);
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
        $quantity = $this->draft['quantity'] ?? null;
        if (! is_string($quantity)) {
            return null;
        }

        try {
            if (isset($this->editorBaseline['id'])) {
                $entry = $this->editingEntry;

                return $entry === null ? null : FoodNutritionCalculator::calculateFromSnapshot(
                    $entry->food_snapshot, $quantity, $entry->quantity_unit, $entry->serving_snapshot,
                );
            }
            if ($this->sourceChanged || ! is_string($this->quantityUnit)) {
                return null;
            }

            return FoodNutritionCalculator::calculate($this->selectedFood, $quantity, $this->quantityUnit, $this->selectedServing);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    public function editEntry(int $id): void
    {
        $entry = $this->findEntry($id, 'update');
        $this->selection = null;
        $this->choosingFood = false;
        $this->draft = ['quantity' => FoodCatalog::format($entry->quantity), 'meal_type' => $entry->meal_type, 'notes' => $entry->notes];
        $this->openEditor(['id' => $entry->id, 'snapshot' => $entry->snapshot()]);
    }

    #[Computed]
    public function editingEntry(): ?FoodDiaryEntry
    {
        if (! isset($this->editorBaseline['id'])) {
            return null;
        }
        $entry = $this->owner()->foodDiaryEntries()->where('diary_date', $this->editorBaseline['date'])->find($this->editorBaseline['id']);
        if ($entry !== null) {
            Gate::authorize('update', $entry);
        }

        return $entry;
    }

    public function saveEntry(ManageFoodDiaryEntry $action): void
    {
        $owner = $this->owner();
        $baseline = $this->editorBaseline;
        abort_if($baseline === null || $this->choosingFood, 404);
        if (isset($baseline['id'])) {
            $action->update($owner, $baseline['date'], $baseline['id'], $baseline['snapshot'], $this->draft);
        } else {
            abort_unless($this->selection !== null && is_string($this->quantityUnit), 422);
            $action->create($owner, $baseline['date'], $baseline['token'], $this->selection, $this->quantityUnit, $this->draft);
        }
        $this->closeForm();
        $this->refreshMeals();
        Flux::toast(variant: 'success', text: __('Diary entry saved.'));
    }

    public function closeForm(): void
    {
        $this->owner();
        $this->editorBaseline = $this->selection = null;
        $this->choosingFood = false;
        $this->resetValidation();
        $this->refreshPreview();
        unset($this->editingEntry);
        Flux::modal('diary-entry')->close();
    }

    public function confirmRemoval(int $id): void
    {
        $entry = $this->findEntry($id, 'delete');
        $this->resetValidation();
        $this->pendingRemoval = ['id' => $id, 'date' => $this->diaryDate, 'snapshot' => $entry->snapshot(), 'name' => $entry->displayName(app()->getLocale())];
        Flux::modal('remove-diary-entry')->show();
    }

    public function removeEntry(ManageFoodDiaryEntry $action): void
    {
        $owner = $this->owner();
        $pending = $this->pendingRemoval;
        abort_if($pending === null, 404);
        $action->remove($owner, $pending['date'], $pending['id'], $pending['snapshot']);
        $this->pendingRemoval = null;
        $this->refreshMeals();
        Flux::modal('remove-diary-entry')->close();
        Flux::toast(variant: 'success', text: __('Diary entry removed.'));
    }

    public function cancelRemoval(): void
    {
        $this->owner();
        $this->pendingRemoval = null;
    }

    private function openEditor(array $identity): void
    {
        $this->resetValidation();
        $this->editorBaseline = [...$identity, 'date' => $this->diaryDate, 'property' => 'draft', 'values' => $this->draft];
        $this->refreshPreview();
        unset($this->editingEntry);
        Flux::modal('diary-entry')->show();
    }

    private function refreshPreview(): void
    {
        unset($this->selectedFood, $this->selectedServing, $this->sourceChanged, $this->preview, $this->portionOptions, $this->quantityUnits);
    }

    private function refreshMeals(): void
    {
        unset($this->meals, $this->totals);
        foreach ($this->meals as $meal => $entries) {
            if ($entries->currentPage() > $entries->lastPage()) {
                $this->setPage($entries->lastPage(), $meal.'Page');
                unset($this->meals);
            }
        }
    }

    private function findEntry(int $id, string $ability): FoodDiaryEntry
    {
        $entry = $this->owner()->foodDiaryEntries()->where('diary_date', $this->diaryDate)->findOrFail($id);
        Gate::authorize($ability, $entry);

        return $entry;
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', FoodDiaryEntry::class);
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId, 403);

        return $user;
    }
};
