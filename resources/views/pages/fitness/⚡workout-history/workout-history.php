<?php

use App\Actions\ManageWorkoutSession;
use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutProgram;
use App\Models\WorkoutSession;
use App\Models\WorkoutSessionExercise;
use App\Support\DateDisplay;
use App\Support\WorkoutHistory;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Workout history')] class extends Component
{
    use WithPagination;

    #[Locked]
    public int $ownerId;

    public array $filterInput = WorkoutHistory::FILTERS;

    #[Locked]
    public array $filters = WorkoutHistory::FILTERS;

    #[Locked]
    public bool $filtersPending = false;

    public string $optionSearch = '';

    /** @var array{id: int, revision: int, name: string, date: string}|null */
    #[Locked]
    public ?array $deletion = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', WorkoutSession::class);
        $this->ownerId = Auth::id();
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    public function updatedFilterInput(): void
    {
        $owner = $this->owner();
        $this->filtersPending = true;
        $input = $this->validate([
            'filterInput' => ['required', 'array:search,from,to,status,program,exercise'],
            ...WorkoutHistory::dateRules($this->filterInput),
            'filterInput.search' => ['nullable', 'string', 'max:120'],
            'filterInput.status' => ['required', Rule::in(['all', 'completed', 'cancelled'])],
            'filterInput.program' => ['nullable', 'regex:/\A(?:ad_hoc|deleted|[1-9][0-9]{0,18})\z/'],
            'filterInput.exercise' => ['nullable', 'integer', 'min:1'],
        ], attributes: [
            ...WorkoutHistory::dateAttributes(), 'filterInput.search' => __('Search workouts'),
            'filterInput.status' => __('Status'), 'filterInput.program' => __('Workout program'), 'filterInput.exercise' => __('Exercise'),
        ])['filterInput'];
        $filters = array_map(fn ($value): string => trim((string) $value), array_replace(WorkoutHistory::FILTERS, $input));
        if (ctype_digit($filters['program']) && ! $owner->workoutPrograms()->whereKey($filters['program'])->exists()) {
            throw ValidationException::withMessages(['filterInput.program' => __('Choose an available workout program.')]);
        }
        if ($filters['exercise'] !== '' && ! Exercise::query()->referenceableBy($owner)->whereKey($filters['exercise'])->exists()) {
            throw ValidationException::withMessages(['filterInput.exercise' => __('Choose an available exercise.')]);
        }

        $this->filtersPending = false;
        if ($filters !== $this->filters) {
            $this->filters = $filters;
            $this->resetPage();
            unset($this->workouts, $this->programOptions, $this->exerciseOptions);
        }
    }

    public function resetFilters(): void
    {
        $this->filterInput = $this->filters = WorkoutHistory::FILTERS;
        $this->filtersPending = false;
        $this->optionSearch = '';
        $this->resetValidation();
        $this->resetPage();
        unset($this->workouts, $this->programOptions, $this->exerciseOptions);
    }

    /** @return LengthAwarePaginator<int, WorkoutSession> */
    #[Computed]
    public function workouts(): LengthAwarePaginator
    {
        return WorkoutHistory::workouts($this->owner(), $this->filters);
    }

    /** @return Collection<int, WorkoutProgram> */
    #[Computed]
    public function programOptions(): Collection
    {
        $owner = $this->owner();
        $used = WorkoutHistory::past($owner)->select('workout_program_id')->whereNotNull('workout_program_id');
        $pattern = WorkoutHistory::searchPattern(mb_substr(trim($this->optionSearch), 0, 120));
        $selected = (int) $this->filters['program'];

        return $owner->workoutPrograms()
            ->where(fn (Builder $options) => $options->where(fn (Builder $names) => $names
                ->whereIn('id', $used)->whereRaw("name LIKE ? ESCAPE '!'", [$pattern]))->orWhereKey($selected))
            ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$selected])
            ->orderBy('name')->orderBy('id')->limit(WorkoutHistory::OPTION_LIMIT)->get(['id', 'name']);
    }

    /** @return Collection<int, Exercise> */
    #[Computed]
    public function exerciseOptions(): Collection
    {
        $owner = $this->owner();
        $used = WorkoutSessionExercise::query()->select('exercise_id')->whereNotNull('exercise_id')
            ->whereIn('workout_session_id', WorkoutHistory::past($owner)->select('id'));
        $pattern = WorkoutHistory::searchPattern(mb_substr(trim($this->optionSearch), 0, 120));
        $selected = (int) $this->filters['exercise'];

        return Exercise::query()->referenceableBy($owner)
            ->where(fn (Builder $options) => $options->where(fn (Builder $names) => $names
                ->whereIn('id', $used)->where(fn (Builder $matches) => $matches
                ->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])->orWhereRaw("name_km LIKE ? ESCAPE '!'", [$pattern])))->orWhereKey($selected))
            ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$selected])
            ->orderBy('name')->orderBy('id')->limit(WorkoutHistory::OPTION_LIMIT)
            ->get(['id', 'user_id', 'name', 'name_km', 'equipment_type']);
    }

    public function confirmDeletion(int $id): void
    {
        $workout = $this->owner()->workoutSessions()->findOrFail($id);
        Gate::authorize('delete', $workout);
        $this->resetValidation('workout');
        $this->deletion = [
            'id' => $workout->id, 'revision' => $workout->revision,
            'name' => $workout->name, 'date' => DateDisplay::general($workout->workout_date),
        ];
        Flux::modal('delete-workout')->show();
    }

    public function deleteWorkout(ManageWorkoutSession $action): void
    {
        $pending = $this->deletion;
        abort_if($pending === null, 404);
        $action->delete($this->owner(), $pending['id'], $pending['revision']);
        unset($this->workouts, $this->programOptions, $this->exerciseOptions);
        if ($this->getPage() > 1 && $this->getPage() > $this->workouts->lastPage()) {
            $this->setPage($this->workouts->lastPage());
            unset($this->workouts);
        }
        Flux::modal('delete-workout')->close();
        $this->closeDeletion();
        Flux::toast(variant: 'success', text: __('Workout deleted.'));
    }

    public function closeDeletion(): void
    {
        $this->deletion = null;
        $this->resetValidation('workout');
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', WorkoutSession::class);
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId, 403);

        return $user;
    }
};
