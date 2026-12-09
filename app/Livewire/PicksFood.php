<?php

namespace App\Livewire;

use App\Models\Food;
use App\Models\FoodServing;
use App\Models\User;
use App\Support\FoodCatalog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

trait PicksFood
{
    private const FILTERS = ['search' => '', 'category' => '', 'source' => 'all'];

    /** @var array<string, mixed> */
    public array $filterInput = self::FILTERS;

    /** @var array{search: string, category: string, source: string} */
    #[Locked]
    public array $filters = self::FILTERS;

    #[Locked]
    public bool $filtersPending = false;

    private bool $checkedFilters = false;

    public mixed $quantityUnit = '';

    #[Locked]
    public bool $choosingFood = false;

    /** @var array{food_id: int, food_version: string, serving_id: ?int, serving_version: ?string}|null */
    #[Locked]
    public ?array $selection = null;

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

    #[Computed]
    public function selectedFood(): ?Food
    {
        return $this->selection === null ? null : FoodCatalog::activeFood($this->owner(), $this->selection['food_id']);
    }

    #[Computed]
    public function selectedServing(): ?FoodServing
    {
        $food = $this->selectedFood;

        return $food === null || ($this->selection['serving_id'] ?? null) === null
            ? null : FoodCatalog::activeServing($this->owner(), $food, $this->selection['serving_id']);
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

    /** @return list<string> */
    #[Computed]
    public function quantityUnits(): array
    {
        return $this->selectedFood === null ? [] : $this->units($this->selectedFood, $this->selectedServing);
    }

    /** @return list<string> */
    protected function units(Food $food, ?FoodServing $serving): array
    {
        if ($serving === null) {
            return [$food->reference_unit];
        }

        return $serving->measure_unit === null ? ['portion'] : ['portion', $serving->measure_unit];
    }

    protected function refreshFoodSelection(): void
    {
        unset($this->selectedFood, $this->selectedServing, $this->sourceChanged, $this->preview, $this->portionOptions, $this->quantityUnits);
    }

    abstract protected function owner(): User;
}
