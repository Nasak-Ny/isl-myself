<?php

use App\Actions\ManageWorkoutProgram;
use App\Actions\StartWorkoutSession;
use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutProgram;
use App\Models\WorkoutProgramDay;
use App\Models\WorkoutProgramExercise;
use App\Support\ExerciseCatalogSearch;
use App\Support\WorkoutPrescription;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Workout Programs')] class extends Component
{
    use WithPagination;

    private const EDITOR_MODALS = [
        'program' => 'edit-workout-program',
        'day' => 'workout-day-editor',
        'exercise' => 'program-exercise-editor',
    ];

    #[Locked]
    public int $ownerId;

    #[Locked]
    public int $programId;

    #[Locked]
    public int $revision;

    #[Locked]
    public string $workoutToken;

    #[Locked]
    public ?string $editor = null;

    #[Locked]
    public ?array $editorBaseline = null;

    #[Locked]
    public ?int $dayId = null;

    #[Locked]
    public ?int $entryId = null;

    #[Locked]
    public ?int $pickedId = null;

    #[Locked]
    public ?string $pickedName = null;

    #[Locked]
    public ?array $recording = null;

    #[Locked]
    public string $formSystem = 'metric';

    #[Locked]
    public bool $pickerOpen = false;

    #[Locked]
    public ?int $detailsId = null;

    #[Locked]
    public ?array $pendingExercise = null;

    public array $programDraft = [];

    public array $dayDraft = [];

    public array $prescription = WorkoutPrescription::EMPTY;

    public array $filterInput = ExerciseCatalogSearch::DEFAULTS;

    #[Locked]
    public array $filters = ExerciseCatalogSearch::DEFAULTS;

    #[Locked]
    public bool $filtersPending = false;

    private bool $checkedFilters = false;

    public function mount(int $program): void
    {
        Gate::authorize('viewAny', WorkoutProgram::class);
        $this->ownerId = Auth::id();
        $this->programId = $program;
        $this->revision = $this->program->revision;
        $this->workoutToken = (string) Str::uuid();
        if (request()->boolean('edit') && Gate::allows('update', $this->program)) {
            $this->editProgram();
        }
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    #[Computed]
    public function program(): WorkoutProgram
    {
        $user = $this->owner();
        $program = $user->workoutPrograms()->with([
            'days.exercises.exercise' => fn ($query) => $query->referenceableBy($user),
        ])->findOrFail($this->programId);
        Gate::authorize('view', $program);

        return $program;
    }

    #[Computed]
    public function units(): string
    {
        return $this->owner()->preferences()->first()->measurement_system ?? 'metric';
    }

    public function reloadProgram(): void
    {
        $this->revision = $this->program->revision;
        $this->closeEditor();
    }

    public function startWorkout(int $dayId, StartWorkoutSession $start): void
    {
        $this->requireClosedEditor();
        $session = $start($this->owner(), $this->workoutToken, $this->programId, $dayId, $this->revision);
        if ($session->creation_token !== $this->workoutToken && $session->status === 'active') {
            session()->flash('workoutNotice', __('You already have an active workout.'));
        }
        $this->redirectRoute('fitness.workouts.show', ['session' => $session->id], navigate: true);
    }

    public function editProgram(): void
    {
        $program = $this->beginEditor('program');
        $this->programDraft = $program->only(['name', 'description']);
        $this->editorBaseline = ['property' => 'programDraft', 'values' => $this->programDraft];
    }

    public function saveProgram(ManageWorkoutProgram $action): void
    {
        abort_unless($this->editor === 'program', 404);
        $this->finished($action->edit($this->owner(), $this->programId, $this->revision, $this->programDraft));
    }

    public function editDay(?int $id = null): void
    {
        $this->beginEditor('day');
        $this->dayId = $id;
        $this->dayDraft = $id === null ? ['name' => '', 'weekday' => null, 'notes' => null] : $this->day($id)->only(['name', 'weekday', 'notes']);
        $this->editorBaseline = ['property' => 'dayDraft', 'values' => $this->dayDraft];
    }

    public function saveDay(ManageWorkoutProgram $action): void
    {
        abort_unless($this->editor === 'day', 404);
        $this->finished($action->saveDay($this->owner(), $this->programId, $this->revision, $this->dayId, $this->dayDraft));
    }

    public function moveDay(int $id, string $direction, ManageWorkoutProgram $action): void
    {
        $this->requireClosedEditor();
        $this->revision = $action->moveDay($this->owner(), $this->programId, $this->revision, $id, $direction);
        unset($this->program);
    }

    public function sortDay(mixed $id, mixed $index, ManageWorkoutProgram $action): void
    {
        $this->requireClosedEditor();
        $this->revision = $action->moveDay($this->owner(), $this->programId, $this->revision, $this->sortableId($id), $this->sortableIndex($index));
        unset($this->program);
    }

    public function removeDay(int $id, ManageWorkoutProgram $action): void
    {
        $this->requireClosedEditor();
        $this->finished($action->removeDay($this->owner(), $this->programId, $this->revision, $id));
    }

    public function addExercise(int $dayId): void
    {
        $this->beginEditor('exercise');
        $this->dayId = $this->day($dayId)->id;
        $this->formSystem = $this->units;
        $this->rememberPrescription(null);
        $this->openPicker();
    }

    public function editExercise(int $dayId, int $entryId): void
    {
        $this->beginEditor('exercise');
        $this->loadEntry($this->entry($dayId, $entryId));
    }

    public function replaceExercise(int $dayId, int $entryId): void
    {
        $this->editExercise($dayId, $entryId);
        $this->openPicker();
    }

    public function refreshExercise(int $dayId, int $entryId): void
    {
        $this->requireClosedEditor();
        $entry = $this->entry($dayId, $entryId);
        abort_if($entry->exercise === null || $entry->exercise->archived_at !== null, 404);
        $this->editExercise($dayId, $entryId);
        $this->applyExercise($this->activeExercise($entry->exercise->id));
    }

    public function openPicker(): void
    {
        $this->editable();
        abort_unless($this->editor === 'exercise', 404);
        $this->pickerOpen = true;
        $this->dispatch('program-exercise-step-changed');
    }

    public function closePicker(): void
    {
        $this->owner();
        abort_unless($this->editor === 'exercise' && $this->recording !== null, 404);
        $this->clearExerciseStep();
        $this->pickerOpen = false;
        $this->dispatch('program-exercise-step-changed');
    }

    public function updatedFilterInput(): void
    {
        $this->owner();
        if (! $this->pickerOpen || $this->checkedFilters) {
            return;
        }

        $this->checkedFilters = true;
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
        $this->owner();
        $this->filters = $this->filterInput = ExerciseCatalogSearch::DEFAULTS;
        $this->filtersPending = false;
        $this->resetValidation(['filterInput', 'filterInput.*']);
        $this->resetPage('pickerPage');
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
        if ($this->dayId === null) {
            return [];
        }

        return $this->day($this->dayId)->exercises->where('id', '!==', $this->entryId)
            ->pluck('exercise_id')->filter()->unique()->values()->all();
    }

    public function chooseExercise(int $id): void
    {
        $this->editable();
        abort_unless($this->editor === 'exercise' && $this->dayId !== null, 404);
        $exercise = $this->selectableExercise($id);
        if (collect($this->prescription)->only($this->incompatibleFields($exercise))->contains(fn (mixed $value): bool => filled($value))) {
            $this->pendingExercise = ['id' => $id, 'name' => $exercise->displayName(app()->getLocale())];
            $this->detailsId = null;
            unset($this->detailExercise);
            $this->dispatch('program-exercise-step-changed');

            return;
        }

        $this->applyExercise($exercise);
    }

    public function confirmExerciseChange(): void
    {
        $this->editable();
        abort_unless($this->editor === 'exercise' && $this->pendingExercise !== null, 404);
        $this->applyExercise($this->selectableExercise($this->pendingExercise['id']));
    }

    public function cancelExerciseChange(): void
    {
        $this->closePicker();
    }

    private function applyExercise(Exercise $exercise): void
    {
        $fields = $this->incompatibleFields($exercise);
        foreach ($fields as $field) {
            $this->prescription[$field] = null;
        }
        if (in_array('planned_load', $fields, true)) {
            $this->prescription['confirm_review'] = false;
        }

        $this->recording = $exercise->recordingConfiguration();
        $this->pickedId = $exercise->id;
        $this->pickedName = $exercise->displayName(app()->getLocale());
        $this->clearExerciseStep();
        $this->pickerOpen = false;
        $this->resetValidation(['program', 'prescription', 'prescription.*']);
        $this->dispatch('program-exercise-step-changed');
    }

    /** @return list<string> */
    private function incompatibleFields(Exercise $exercise): array
    {
        $next = $exercise->recordingConfiguration();
        $fields = [];
        if ($this->recording !== null && $next['tracking_mode'] !== $this->recording['tracking_mode']) {
            $fields = ['planned_reps_min', 'planned_reps_max', 'planned_duration_seconds'];
        }
        if ($this->pickedId !== $exercise->id || $this->recording !== $next) {
            $fields[] = 'planned_load';
        }

        return $fields;
    }

    public function savePrescription(ManageWorkoutProgram $action): void
    {
        abort_unless($this->editor === 'exercise' && ! $this->pickerOpen && $this->pendingExercise === null && $this->dayId !== null && $this->recording !== null, 404);
        $this->finished($action->saveExercise(
            $this->owner(), $this->programId, $this->revision, $this->dayId, $this->entryId,
            $this->pickedId, $this->pickedId === null ? null : $this->recording, $this->formSystem, $this->prescription,
        ));
    }

    public function moveExercise(int $dayId, int $entryId, string $direction, ManageWorkoutProgram $action): void
    {
        $this->requireClosedEditor();
        $this->revision = $action->moveExercise($this->owner(), $this->programId, $this->revision, $dayId, $entryId, $direction);
        unset($this->program);
    }

    public function sortExercise(mixed $entryId, mixed $index, mixed $dayId, ManageWorkoutProgram $action): void
    {
        $this->requireClosedEditor();
        $this->revision = $action->moveExercise(
            $this->owner(), $this->programId, $this->revision, $this->sortableId($dayId), $this->sortableId($entryId), $this->sortableIndex($index),
        );
        unset($this->program);
    }

    public function removeExercise(int $dayId, int $entryId, ManageWorkoutProgram $action): void
    {
        $this->requireClosedEditor();
        $this->finished($action->removeExercise($this->owner(), $this->programId, $this->revision, $dayId, $entryId));
    }

    public function showCatalogDetails(int $id): void
    {
        abort_unless($this->pickerOpen, 404);
        $this->detailsId = $this->activeExercise($id)->id;
        unset($this->detailExercise);
        $this->dispatch('program-exercise-step-changed');
    }

    public function showEntryDetails(int $dayId, int $entryId): void
    {
        $this->requireClosedEditor();
        $exercise = $this->entry($dayId, $entryId)->exercise;
        abort_if($exercise === null, 404);
        $this->detailsId = $exercise->id;
        unset($this->detailExercise);
        Flux::modal('program-exercise-details')->show();
    }

    #[Computed]
    public function detailExercise(): ?Exercise
    {
        $user = $this->owner();

        return $this->detailsId === null ? null : Exercise::query()->referenceableBy($user)->with('muscles')->find($this->detailsId);
    }

    public function closeDetails(): void
    {
        $this->owner();
        $this->detailsId = null;
        unset($this->detailExercise);
        if ($this->pickerOpen) {
            $this->dispatch('program-exercise-step-changed');
        }
    }

    public function closeEditor(): void
    {
        $this->owner();
        $modal = self::EDITOR_MODALS[$this->editor ?? ''] ?? null;
        $this->editor = null;
        $this->editorBaseline = null;
        $this->dayId = $this->entryId = $this->pickedId = null;
        $this->pickedName = null;
        $this->recording = null;
        $this->pickerOpen = false;
        $this->clearExerciseStep();
        $this->reset(['programDraft', 'dayDraft', 'prescription']);
        $this->resetValidation();
        if ($modal !== null) {
            Flux::modal($modal)->close();
        }
    }

    private function beginEditor(string $editor): WorkoutProgram
    {
        $this->requireClosedEditor();
        $program = $this->editable();
        $this->editor = $editor;
        $this->resetValidation();
        if ($editor === 'exercise') {
            $this->resetFilters();
        }
        Flux::modal(self::EDITOR_MODALS[$editor])->show();

        return $program;
    }

    private function loadEntry(WorkoutProgramExercise $entry): void
    {
        $this->dayId = $entry->workout_program_day_id;
        $this->entryId = $entry->id;
        $this->recording = $entry->recordingConfiguration();
        $this->pickedName = $entry->exercise?->displayName(app()->getLocale());
        $this->formSystem = $this->units;
        $this->prescription = WorkoutPrescription::draft($entry, $this->formSystem);
        $this->rememberPrescription($entry->exercise_id);
    }

    private function rememberPrescription(?int $exerciseId): void
    {
        $this->editorBaseline = [
            'property' => 'prescription', 'values' => $this->prescription,
            'exerciseId' => $exerciseId, 'recording' => $this->recording,
        ];
    }

    private function finished(int $revision): void
    {
        $this->revision = $revision;
        $this->closeEditor();
        unset($this->program);
        Flux::toast(variant: 'success', text: __('Program saved.'));
    }

    private function requireClosedEditor(): void
    {
        $this->owner();
        if ($this->editor !== null) {
            throw ValidationException::withMessages(['program' => __('Save or cancel the open editor first.')]);
        }
    }

    private function sortableId(mixed $id): int
    {
        abort_unless(
            (is_int($id) || is_string($id))
                && filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false,
            404,
        );

        return (int) $id;
    }

    private function sortableIndex(mixed $index): int
    {
        if (! is_int($index)) {
            throw ValidationException::withMessages(['program' => __('Choose a position within this list.')]);
        }

        return $index;
    }

    private function editable(): WorkoutProgram
    {
        $program = $this->program;
        Gate::authorize('update', $program);
        if ($program->revision !== $this->revision) {
            throw ValidationException::withMessages(['program' => __('This program changed elsewhere. Reload the program before saving.')]);
        }

        return $program;
    }

    private function day(int $id): WorkoutProgramDay
    {
        return $this->program->days->findOrFail($id);
    }

    private function entry(int $dayId, int $entryId): WorkoutProgramExercise
    {
        return $this->day($dayId)->exercises->findOrFail($entryId);
    }

    private function activeExercise(int $id): Exercise
    {
        $exercise = Exercise::query()->readableBy($this->owner())->whereNull('archived_at')->findOrFail($id);
        Gate::authorize('view', $exercise);

        return $exercise;
    }

    private function selectableExercise(int $id): Exercise
    {
        $exercise = $this->activeExercise($id);
        if (in_array($exercise->id, $this->addedExerciseIds, true)) {
            throw ValidationException::withMessages(['program' => __('This exercise is already on this day. Update the existing prescription to add sets.')]);
        }

        return $exercise;
    }

    private function clearExerciseStep(): void
    {
        $this->detailsId = null;
        $this->pendingExercise = null;
        unset($this->detailExercise);
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', WorkoutProgram::class);
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId, 403);

        return $user;
    }
};
