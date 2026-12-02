<?php

use App\Actions\ManageWorkoutProgram;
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
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Workout Programs')] class extends Component
{
    use WithPagination;

    #[Locked]
    public int $ownerId;

    #[Locked]
    public int $programId;

    #[Locked]
    public int $revision;

    #[Locked]
    public ?string $editor = null;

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

    public function editProgram(): void
    {
        $program = $this->beginEditor('program');
        $this->programDraft = $program->only(['name', 'description']);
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
        $this->chooseExercise($entry->exercise->id);
    }

    public function openPicker(): void
    {
        $this->editable();
        abort_unless($this->editor === 'exercise', 404);
        $this->resetFilters();
        $this->pickerOpen = true;
    }

    public function closePicker(): void
    {
        $this->owner();
        $this->pickerOpen = false;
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

    public function chooseExercise(int $id): void
    {
        $this->editable();
        abort_unless($this->editor === 'exercise' && $this->dayId !== null, 404);
        $exercise = $this->activeExercise($id);
        $next = $exercise->recordingConfiguration();
        if ($this->recording !== null && $next['tracking_mode'] !== $this->recording['tracking_mode']) {
            $this->prescription['planned_reps_min'] = $this->prescription['planned_reps_max'] = null;
            $this->prescription['planned_duration_seconds'] = null;
        }
        if ($this->pickedId !== $id || $this->recording !== $next) {
            $this->prescription['planned_load'] = null;
            $this->prescription['confirm_review'] = false;
        }

        $this->recording = $next;
        $this->pickedId = $id;
        $this->pickedName = $exercise->displayName(app()->getLocale());
        $this->pickerOpen = false;
        $this->resetValidation(['program', 'prescription', 'prescription.*']);
        $this->dispatch('program-editor-opened');
    }

    public function savePrescription(ManageWorkoutProgram $action): void
    {
        abort_unless($this->editor === 'exercise' && $this->dayId !== null && $this->recording !== null, 404);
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

    public function removeExercise(int $dayId, int $entryId, ManageWorkoutProgram $action): void
    {
        $this->requireClosedEditor();
        $this->finished($action->removeExercise($this->owner(), $this->programId, $this->revision, $dayId, $entryId));
    }

    public function showCatalogDetails(int $id): void
    {
        abort_unless($this->pickerOpen, 404);
        $this->showDetails($this->activeExercise($id));
    }

    public function showEntryDetails(int $dayId, int $entryId): void
    {
        $exercise = $this->entry($dayId, $entryId)->exercise;
        abort_if($exercise === null, 404);
        $this->showDetails($exercise);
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
    }

    public function closeEditor(): void
    {
        $this->owner();
        $this->editor = null;
        $this->dayId = $this->entryId = $this->pickedId = null;
        $this->pickedName = null;
        $this->recording = null;
        $this->pickerOpen = false;
        $this->reset(['programDraft', 'dayDraft', 'prescription']);
        $this->resetValidation();
    }

    private function beginEditor(string $editor): WorkoutProgram
    {
        $this->requireClosedEditor();
        $program = $this->editable();
        $this->editor = $editor;
        $this->resetValidation();
        $this->dispatch('program-editor-opened');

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

    private function showDetails(Exercise $exercise): void
    {
        $this->detailsId = $exercise->id;
        unset($this->detailExercise);
        Flux::modal('program-exercise-details')->show();
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', WorkoutProgram::class);
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId, 403);

        return $user;
    }
};
