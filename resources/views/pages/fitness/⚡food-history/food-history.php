<?php

use App\Livewire\FoodDiaryPage;
use App\Models\FoodDiaryEntry;
use App\Support\FoodCatalog;
use App\Support\FoodHistory;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\WithPagination;

new #[Title('Food History')] class extends FoodDiaryPage
{
    use WithPagination;

    public array $filterInput = FoodHistory::FILTERS;

    #[Locked]
    public array $filters = FoodHistory::FILTERS;

    #[Locked]
    public bool $filtersPending = false;

    #[Locked]
    public ?int $detailsId = null;

    private bool $checkedFilters = false;

    public function updatedFilterInput(): void
    {
        $this->owner();
        if ($this->checkedFilters) {
            return;
        }

        $this->checkedFilters = true;
        $this->filtersPending = true;
        $dateRules = ['bail', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.FoodDiaryEntry::EARLIEST_DATE];
        $input = $this->validate([
            'filterInput' => ['required', 'array:search,from,to,meal,category,estimate'],
            'filterInput.search' => ['nullable', 'string', 'max:120'],
            'filterInput.from' => $dateRules,
            'filterInput.to' => [...$dateRules, ...(filled($this->filterInput['from'] ?? null) ? ['after_or_equal:filterInput.from'] : [])],
            'filterInput.meal' => ['nullable', 'string', Rule::in(array_keys(FoodDiaryEntry::MEALS))],
            'filterInput.category' => ['nullable', 'string', Rule::in(array_keys(FoodCatalog::CATEGORIES))],
            'filterInput.estimate' => ['nullable', 'string', Rule::in(array_keys(FoodHistory::ESTIMATES))],
        ], attributes: [
            'filterInput' => __('Filters'), 'filterInput.search' => __('Search foods and brands'),
            'filterInput.from' => __('Start date'), 'filterInput.to' => __('End date'),
            'filterInput.meal' => __('Meal'), 'filterInput.category' => __('Category'),
            'filterInput.estimate' => __('Estimate status'),
        ])['filterInput'];

        $filters = array_map(fn (?string $value): string => trim($value ?? ''), array_replace(FoodHistory::FILTERS, $input));
        $this->filtersPending = false;
        if ($filters !== $this->filters) {
            $this->filters = $filters;
            $this->resetPage();
            unset($this->entries);
        }
    }

    public function resetFilters(): void
    {
        $this->owner();
        $this->filterInput = $this->filters = FoodHistory::FILTERS;
        $this->filtersPending = false;
        $this->resetValidation(['filterInput', 'filterInput.*']);
        $this->resetPage();
        unset($this->entries);
    }

    /** @return LengthAwarePaginator<int, FoodDiaryEntry> */
    #[Computed]
    public function entries(): LengthAwarePaginator
    {
        return FoodHistory::entries($this->owner(), $this->filters);
    }

    public function showDetails(int $id): void
    {
        $this->findEntry($id, 'view');
        $this->detailsId = $id;
        unset($this->details);
        Flux::modal('food-history-details')->show();
    }

    #[Computed]
    public function details(): ?FoodDiaryEntry
    {
        if ($this->detailsId === null) {
            return null;
        }

        $entry = $this->entryQuery($this->owner())->withSharedImage()->find($this->detailsId);
        if ($entry !== null) {
            Gate::authorize('view', $entry);
        }

        return $entry;
    }

    public function closeDetails(): void
    {
        $this->owner();
        $this->detailsId = null;
        unset($this->details);
    }

    protected function allowsDateCorrection(): bool
    {
        return true;
    }

    protected function refreshEntries(): void
    {
        unset($this->entries, $this->details);
        if ($this->getPage() > 1 && $this->getPage() > $this->entries->lastPage()) {
            $this->setPage($this->entries->lastPage());
            unset($this->entries);
        }
    }
};
