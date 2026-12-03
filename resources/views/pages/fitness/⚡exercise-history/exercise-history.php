<?php

use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutSessionExercise;
use App\Support\WorkoutHistory;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Exercise history')] class extends Component
{
    use WithPagination;

    #[Locked]
    public int $ownerId;

    #[Locked]
    public int $exerciseId;

    public array $filterInput = WorkoutHistory::DATES;

    #[Locked]
    public array $filters = WorkoutHistory::DATES;

    #[Locked]
    public bool $filtersPending = false;

    public function mount(int $exercise): void
    {
        Gate::authorize('viewAny', Exercise::class);
        $this->ownerId = Auth::id();
        $this->exerciseId = $exercise;
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    #[Computed]
    public function exercise(): Exercise
    {
        $exercise = Exercise::query()->referenceableBy($this->owner())->findOrFail($this->exerciseId);
        Gate::authorize('viewHistory', $exercise);

        return $exercise;
    }

    #[Computed]
    public function unitSystem(): string
    {
        return $this->owner()->preferences()->first()->measurement_system ?? 'metric';
    }

    /** @return LengthAwarePaginator<int, WorkoutSessionExercise> */
    #[Computed]
    public function performances(): LengthAwarePaginator
    {
        return WorkoutHistory::performances($this->owner(), $this->exercise, $this->filters);
    }

    public function updatedFilterInput(): void
    {
        $this->filtersPending = true;
        $valid = $this->validate([
            'filterInput' => ['required', 'array:from,to'],
            ...WorkoutHistory::dateRules($this->filterInput),
        ], attributes: WorkoutHistory::dateAttributes())['filterInput'];
        $filters = ['from' => $valid['from'] ?? '', 'to' => $valid['to'] ?? ''];
        $this->filtersPending = false;
        if ($filters !== $this->filters) {
            $this->filters = $filters;
            $this->resetPage();
            unset($this->performances);
        }
    }

    public function resetFilters(): void
    {
        $this->filterInput = $this->filters = WorkoutHistory::DATES;
        $this->filtersPending = false;
        $this->resetValidation();
        $this->resetPage();
        unset($this->performances);
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', Exercise::class);
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId, 403);

        return $user;
    }
};
