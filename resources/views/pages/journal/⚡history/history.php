<?php

use App\Livewire\JournalPage;
use App\Models\JournalEntry;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\WithPagination;

new #[Title('Journal History')] class extends JournalPage
{
    use WithPagination;

    private const FILTERS = ['search' => '', 'from' => '', 'to' => ''];

    public array $filterInput = self::FILTERS;

    #[Locked]
    public array $filters = self::FILTERS;

    #[Locked]
    public bool $filtersPending = false;

    private bool $checkedFilters = false;

    public function updatedFilterInput(): void
    {
        $this->owner();
        if ($this->checkedFilters) {
            return;
        }

        $this->checkedFilters = true;
        $this->filtersPending = true;
        $dates = JournalEntry::dateRules('nullable');
        $input = $this->validate([
            'filterInput' => ['required', 'array:search,from,to'],
            'filterInput.search' => ['nullable', 'string', 'max:120'],
            'filterInput.from' => $dates,
            'filterInput.to' => [...$dates, ...(filled($this->filterInput['from'] ?? null) ? ['after_or_equal:filterInput.from'] : [])],
        ], attributes: [
            'filterInput' => __('Filters'), 'filterInput.search' => __('Search journal entries'),
            'filterInput.from' => __('From date'), 'filterInput.to' => __('To date'),
        ])['filterInput'];

        $filters = ['search' => trim($input['search'] ?? ''), 'from' => $input['from'] ?? '', 'to' => $input['to'] ?? ''];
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
        $this->filterInput = $this->filters = self::FILTERS;
        $this->filtersPending = false;
        $this->resetValidation(['filterInput', 'filterInput.*']);
        $this->resetPage();
        unset($this->entries);
    }

    /** @return LengthAwarePaginator<int, JournalEntry> */
    #[Computed]
    public function entries(): LengthAwarePaginator
    {
        $query = $this->owner()->journalEntries();
        if ($this->filters['search'] !== '') {
            $pattern = '%'.strtr(Str::lower($this->filters['search']), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->whereRaw("LOWER(content) LIKE ? ESCAPE '!'", [$pattern]);
        }
        if ($this->filters['from'] !== '') {
            $query->where('journal_date', '>=', $this->filters['from']);
        }
        if ($this->filters['to'] !== '') {
            $query->where('journal_date', '<=', $this->filters['to']);
        }

        return $query->latest('journal_date')->paginate(15, ['id', 'journal_date', 'content']);
    }

    protected function refreshEntries(): void
    {
        unset($this->entries);
        if ($this->entries->currentPage() > $this->entries->lastPage()) {
            $this->setPage($this->entries->lastPage());
            unset($this->entries);
        }
    }
};
