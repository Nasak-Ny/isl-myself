<?php

use App\Actions\ManageWorkoutSession;
use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Models\WorkoutSessionExercise;
use App\Models\WorkoutSet;
use App\Support\ExerciseCatalogSearch;
use App\Support\PreviousWorkoutSets;
use App\Support\WorkoutSetValues;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Workouts')] class extends Component
{
    use WithPagination;

    #[Locked]
    public int $ownerId;

    #[Locked]
    public int $sessionId;

    #[Locked]
    public int $revision;

    #[Locked]
    public string $unitSystem = 'metric';

    #[Locked]
    public int $startedAt = 0;

    #[Locked]
    public int $serverClock = 0;

    #[Locked]
    public ?int $restEnds = null;

    /** @var array<int, array{load: ?string, reps: ?int, duration: ?int}> */
    #[Locked]
    public array $setBaselines = [];

    /** @var array<int, array<string, mixed>> */
    public array $setDrafts = [];

    public array $filterInput = ExerciseCatalogSearch::DEFAULTS;

    #[Locked]
    public array $filters = ExerciseCatalogSearch::DEFAULTS;

    #[Locked]
    public bool $filtersPending = false;

    #[Locked]
    public bool $pickerOpen = false;

    #[Locked]
    public ?int $detailsId = null;

    #[Locked]
    public ?string $review = null;

    #[Locked]
    public ?int $removeSetId = null;

    #[Locked]
    public ?int $removeExerciseId = null;

    #[Locked]
    public bool $removeExerciseHasDrafts = false;

    #[Locked]
    public bool $reviewSkips = false;

    public ?string $finishNotes = null;

    #[Locked]
    public ?string $detailsTarget = null;

    #[Locked]
    public ?int $detailsRecord = null;

    #[Locked]
    public bool $editRest = false;

    #[Locked]
    public bool $correcting = false;

    #[Locked]
    public ?string $correctionMode = null;

    #[Locked]
    public ?string $correctionLabel = null;

    /** @var array{property: string, values: array<string, mixed>}|null */
    #[Locked]
    public ?array $editorBaseline = null;

    public array $details = [];

    public function mount(int $session): void
    {
        Gate::authorize('viewAny', WorkoutSession::class);
        $this->ownerId = Auth::id();
        $this->sessionId = $session;
        $this->startedAt = $this->workout->started_at->getTimestamp();
        $this->revision = $this->workout->revision;
        $this->unitSystem = $this->currentUnits;
        $this->syncInputs();
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    public function dehydrate(): void
    {
        $this->serverClock = $this->workout->status === 'active' ? now()->getTimestampMs() : 0;
    }

    #[Computed]
    public function workout(): WorkoutSession
    {
        $owner = $this->owner();
        $workout = $owner->workoutSessions()->with([
            'exercises.sets', 'exercises.exercise' => fn ($catalog) => $catalog->referenceableBy($owner),
        ])->findOrFail($this->sessionId);
        Gate::authorize('view', $workout);

        return $workout;
    }

    #[Computed]
    public function currentUnits(): string
    {
        return $this->owner()->preferences()->first()->measurement_system ?? 'metric';
    }

    /** @return array<int, array<string, WorkoutSet>> */
    #[Computed]
    public function previousSets(): array
    {
        return PreviousWorkoutSets::forSession($this->workout);
    }

    public function reloadWorkout(): void
    {
        unset($this->workout, $this->currentUnits);
        $this->revision = $this->workout->revision;
        $this->unitSystem = $this->currentUnits;
        $this->setDrafts = $this->setBaselines = [];
        $this->syncInputs();
        $this->resetValidation();
        $this->closeWorkoutDetails();
        $this->closeReview();
    }

    public function openPicker(): void
    {
        $this->editable();
        $this->pickerOpen = true;
        $this->detailsId = null;
        Flux::modal('workout-picker')->show();
    }

    public function closePicker(): void
    {
        $this->pickerOpen = false;
        $this->detailsId = null;
        $this->resetFilters();
        Flux::modal('workout-picker')->close();
    }

    public function updatedFilterInput(): void
    {
        if (! $this->pickerOpen) {
            return;
        }

        $this->filtersPending = true;
        $validated = $this->validate(ExerciseCatalogSearch::rules(false), attributes: ExerciseCatalogSearch::attributes());
        $filters = ExerciseCatalogSearch::normalize($validated['filterInput']);
        $this->filtersPending = false;
        if ($filters !== $this->filters) {
            $this->filters = $filters;
            $this->resetPage('pickerPage');
            unset($this->exerciseOptions);
        }
    }

    public function resetFilters(): void
    {
        $this->filterInput = $this->filters = ExerciseCatalogSearch::DEFAULTS;
        $this->filtersPending = false;
        $this->resetPage('pickerPage');
        $this->resetValidation(['filterInput', 'filterInput.*']);
        unset($this->exerciseOptions);
    }

    /** @return LengthAwarePaginator<int, Exercise> */
    #[Computed]
    public function exerciseOptions(): LengthAwarePaginator
    {
        return ExerciseCatalogSearch::paginate($this->owner(), $this->filters, 'pickerPage');
    }

    /** @return list<int> */
    #[Computed]
    public function addedExerciseIds(): array
    {
        return $this->workout->exercises->pluck('exercise_id')->filter()->unique()->values()->all();
    }

    public function chooseExercise(int $id, ManageWorkoutSession $action): void
    {
        abort_unless($this->pickerOpen, 404);
        $this->changed($action->addExercise($this->owner(), $this->sessionId, $this->revision, $id));
        $this->closePicker();
    }

    public function showCatalogDetails(int $id): void
    {
        abort_unless($this->pickerOpen, 404);
        $this->detailsId = Exercise::query()->readableBy($this->owner())->whereNull('archived_at')->findOrFail($id)->id;
        unset($this->detailExercise);
    }

    public function showSessionExerciseDetails(int $id): void
    {
        $entry = $this->workout->exercises->findOrFail($id);
        $this->detailsId = $entry->exercise_id;
        unset($this->detailExercise);
        abort_if($this->detailExercise === null, 404);
        Flux::modal('workout-exercise-details')->show();
    }

    public function closeExerciseDetails(): void
    {
        $this->detailsId = null;
        unset($this->detailExercise);
    }

    #[Computed]
    public function detailExercise(): ?Exercise
    {
        return $this->detailsId === null ? null : Exercise::query()->referenceableBy($this->owner())->with('muscles')->find($this->detailsId);
    }

    public function addSet(int $exercise, ManageWorkoutSession $action): void
    {
        $this->changed($action->addSet($this->owner(), $this->sessionId, $this->revision, $exercise));
    }

    public function saveSet(int $id, bool $correction, ManageWorkoutSession $action): void
    {
        $draft = $this->setDrafts[$id] ?? [];
        if (! is_array($draft)) {
            throw ValidationException::withMessages(['setDrafts.'.$id => __('Enter valid values for this set.')]);
        }
        $this->changed($action->saveSet($this->owner(), $this->sessionId, $this->revision, $id, $this->unitSystem, $draft, $correction), $id);
        $this->resetValidation(['setDrafts.'.$id, 'setDrafts.'.$id.'.*']);
    }

    public function updateSet(int $id, string $operation, ManageWorkoutSession $action): void
    {
        $previous = $this->setBaselines[$id] ?? null;
        $reset = in_array($operation, ['reopen', 'skip'], true) ? $id : null;
        $this->changed($action->updateSet($this->owner(), $this->sessionId, $this->revision, $id, $operation), $reset);
        if ($operation === 'reopen' && $previous !== null) {
            $this->setDrafts[$id] = $previous;
        }
    }

    public function requestRemoveSet(int $id): void
    {
        $set = $this->editable()->sets()->findOrFail($id);
        $this->review = 'remove';
        $this->removeSetId = $set->id;
        Flux::modal('workout-review')->show();
    }

    public function removeConfirmedSet(ManageWorkoutSession $action): void
    {
        abort_unless($this->review === 'remove' && $this->removeSetId !== null, 404);
        $this->changed($action->removeSet($this->owner(), $this->sessionId, $this->revision, $this->removeSetId, true));
        $this->closeReview();
    }

    public function requestRemoveExercise(int $id, bool $hasDrafts, ManageWorkoutSession $action): void
    {
        $entry = $this->editable()->exercises->findOrFail($id);
        if (! $hasDrafts && ! $entry->sets->contains('status', 'completed')) {
            $this->changed($action->removeExercise($this->owner(), $this->sessionId, $this->revision, $id));

            return;
        }

        $this->review = 'remove-exercise';
        $this->removeExerciseId = $id;
        $this->removeExerciseHasDrafts = $hasDrafts;
        Flux::modal('workout-review')->show();
    }

    public function removeConfirmedExercise(ManageWorkoutSession $action): void
    {
        abort_unless($this->review === 'remove-exercise' && $this->removeExerciseId !== null, 404);
        $this->changed($action->removeExercise($this->owner(), $this->sessionId, $this->revision, $this->removeExerciseId, true));
        $this->closeReview();
    }

    public function sortExercise(mixed $id, mixed $position, ManageWorkoutSession $action): void
    {
        abort_unless((is_int($id) || is_string($id)) && filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false, 404);
        if (! is_int($position)) {
            throw ValidationException::withMessages(['workout' => __('Choose a position within this list.')]);
        }
        $this->changed($action->moveExercise($this->owner(), $this->sessionId, $this->revision, (int) $id, $position));
    }

    public function moveExercise(int $id, string $direction, ManageWorkoutSession $action): void
    {
        $this->changed($action->moveExercise($this->owner(), $this->sessionId, $this->revision, $id, $direction));
    }

    public function openWorkoutDetails(string $target = 'session', ?int $id = null): void
    {
        $workout = $this->editable();
        $record = match ($target) {
            'session' => $workout,
            'exercise' => $workout->exercises->findOrFail($id),
            'set' => $workout->sets()->findOrFail($id),
            default => abort(404),
        };
        $this->detailsTarget = $target;
        $this->detailsRecord = $id;
        $this->editRest = $record instanceof WorkoutSessionExercise && $record->planned_sets === null;
        $this->details = ['notes' => $record->notes];
        if ($record instanceof WorkoutSession) {
            $this->details['name'] = $record->name;
        }
        if ($this->editRest) {
            $this->details['rest_seconds'] = $record->rest_seconds;
        }
        $this->editorBaseline = ['property' => 'details', 'values' => $this->details];
        Flux::modal('workout-details')->show();
    }

    public function openCorrection(string $target = 'session', ?int $id = null): void
    {
        $workout = $this->editable('correct');
        abort_if($this->detailsTarget !== null, 409);
        $record = match ($target) {
            'session' => $workout,
            'exercise' => $workout->exercises->findOrFail($id),
            'set' => $workout->sets()->with('workoutSessionExercise')->findOrFail($id),
            default => abort(404),
        };

        $this->correcting = true;
        $this->detailsTarget = $target;
        $this->detailsRecord = $id;
        $this->unitSystem = $this->currentUnits;
        $this->details = ['notes' => $record->notes];
        if ($record instanceof WorkoutSession) {
            $this->details += ['name' => $record->name, 'workout_date' => $record->workout_date->toDateString()];
        } elseif ($record instanceof WorkoutSessionExercise) {
            $this->correctionLabel = $record->displayName(app()->getLocale());
        } else {
            $entry = $record->workoutSessionExercise;
            $this->correctionLabel = $entry->displayName(app()->getLocale()).' · '.__('Set :number', ['number' => $record->position]);
            $this->details['set_type'] = $record->set_type;
            if ($record->status === 'completed') {
                $this->correctionMode = $entry->tracking_mode;
                $this->details += WorkoutSetValues::draft($record, $entry, $this->unitSystem);
            }
        }
        $this->editorBaseline = ['property' => 'details', 'values' => $this->details];
        Flux::modal('workout-details')->show();
    }

    public function saveWorkoutDetails(ManageWorkoutSession $action): void
    {
        abort_if($this->detailsTarget === null, 404);
        $owner = $this->owner();
        if ($this->correcting) {
            $revision = $action->correct($owner, $this->sessionId, $this->revision, $this->detailsTarget, $this->detailsRecord, $this->unitSystem, $this->details);
            Flux::toast(variant: 'success', text: $revision === $this->revision ? __('No corrections to save.') : __('Workout correction saved.'));
        } else {
            $revision = $action->saveDetails($owner, $this->sessionId, $this->revision, $this->detailsTarget, $this->detailsRecord, $this->details);
        }
        $this->changed($revision);
        $this->closeWorkoutDetails();
    }

    public function closeWorkoutDetails(): void
    {
        $this->editorBaseline = $this->detailsTarget = $this->detailsRecord = null;
        $this->details = [];
        $this->editRest = false;
        $this->correcting = false;
        $this->correctionMode = $this->correctionLabel = null;
        $this->resetValidation(['details', 'details.*']);
        Flux::modal('workout-details')->close();
    }

    public function adjustRest(int $delta, ManageWorkoutSession $action): void
    {
        $this->changed($action->adjustRest($this->owner(), $this->sessionId, $this->revision, $delta));
    }

    public function reviewWorkout(string $kind): void
    {
        abort_unless(in_array($kind, ['finish', 'cancel'], true), 404);
        $workout = $this->editable();
        $this->review = $kind;
        $this->reviewSkips = $workout->sets()->where('status', 'pending')->exists();
        $this->finishNotes = $workout->notes;
        Flux::modal('workout-review')->show();
    }

    public function closeReview(): void
    {
        $this->review = $this->removeSetId = null;
        $this->removeExerciseId = null;
        $this->removeExerciseHasDrafts = false;
        $this->resetValidation(['finishNotes']);
        Flux::modal('workout-review')->close();
    }

    public function confirmEnd(ManageWorkoutSession $action): void
    {
        $revision = match ($this->review) {
            'finish' => $action->finish($this->owner(), $this->sessionId, $this->revision, $this->reviewSkips, $this->finishNotes ?? ''),
            'cancel' => $action->cancel($this->owner(), $this->sessionId, $this->revision),
            default => abort(404),
        };
        $this->changed($revision);
        $this->closeReview();
    }

    private function changed(int $revision, ?int $resetSet = null): void
    {
        $this->revision = $revision;
        unset($this->workout, $this->previousSets);
        $this->syncInputs($resetSet);
        $this->resetValidation('workout');
    }

    private function syncInputs(?int $resetSet = null): void
    {
        $workout = $this->workout;
        $this->restEnds = $workout->rest_ends_at?->getTimestamp();
        $baselines = [];
        if ($workout->status === 'active') {
            foreach ($workout->exercises as $entry) {
                foreach ($entry->sets as $set) {
                    $values = WorkoutSetValues::draft($set, $entry, $this->unitSystem);
                    $baselines[$set->id] = $values;
                    if ($set->id === $resetSet || ! array_key_exists($set->id, $this->setBaselines)) {
                        $this->setDrafts[$set->id] = $values;
                    }
                }
            }
        }
        $this->setDrafts = array_intersect_key($this->setDrafts, $baselines);
        $this->setBaselines = $baselines;
    }

    private function editable(string $ability = 'update'): WorkoutSession
    {
        $workout = $this->workout;
        Gate::authorize($ability, $workout);
        if ($workout->revision !== $this->revision) {
            throw ValidationException::withMessages(['workout' => __('This workout changed elsewhere. Reload the workout before saving.')]);
        }

        return $workout;
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', WorkoutSession::class);
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId, 403);

        return $user;
    }
};
