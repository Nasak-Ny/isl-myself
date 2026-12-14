<?php

use App\Models\RecoveryEntry;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Recovery history')] class extends Component
{
    use WithPagination;

    private const DEFAULT_FILTERS = ['from' => '', 'to' => ''];

    #[Locked]
    public int $ownerId;

    /** @var array<string, mixed> */
    public array $filterInput = self::DEFAULT_FILTERS;

    /** @var array{from: string, to: string} */
    #[Locked]
    public array $filters = self::DEFAULT_FILTERS;

    #[Locked]
    public bool $filtersPending = false;

    public function mount(): void
    {
        Gate::authorize('viewAny', RecoveryEntry::class);
        $this->ownerId = Auth::user()->id;
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    public function updatedFilterInput(): void
    {
        $this->owner();
        $this->filtersPending = true;
        $this->resetValidation(['filterInput', 'filterInput.*']);
        $dateRules = ['bail', 'nullable', 'string', 'date_format:Y-m-d', 'after_or_equal:'.RecoveryEntry::EARLIEST_DATE];
        $input = $this->validate([
            'filterInput' => ['required', 'array:from,to'],
            'filterInput.from' => $dateRules,
            'filterInput.to' => [...$dateRules, ...(filled($this->filterInput['from'] ?? null) ? ['after_or_equal:filterInput.from'] : [])],
        ], attributes: [
            'filterInput' => __('Filters'), 'filterInput.from' => __('Start date'), 'filterInput.to' => __('End date'),
        ])['filterInput'];

        $filters = ['from' => $input['from'] ?? '', 'to' => $input['to'] ?? ''];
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
        $this->filterInput = $this->filters = self::DEFAULT_FILTERS;
        $this->filtersPending = false;
        $this->resetValidation(['filterInput', 'filterInput.*']);
        $this->resetPage();
        unset($this->entries);
    }

    /** @return LengthAwarePaginator<int, RecoveryEntry> */
    #[Computed]
    public function entries(): LengthAwarePaginator
    {
        return $this->owner()->recoveryEntries()
            ->when($this->filters['from'] !== '', fn ($query) => $query->where('recovery_date', '>=', $this->filters['from']))
            ->when($this->filters['to'] !== '', fn ($query) => $query->where('recovery_date', '<=', $this->filters['to']))
            ->latest('recovery_date')
            ->paginate(12);
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', RecoveryEntry::class);
        $owner = Auth::user();
        abort_unless($owner->id === $this->ownerId, 403);

        return $owner;
    }
};
