<?php

use App\Actions\ManageExercise;
use App\Models\Exercise;
use App\Models\User;
use App\Support\ExerciseCatalogSearch;
use App\Support\ExerciseClassification;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Exercise Library')] class extends Component
{
    use WithPagination;

    private const EMPTY_DRAFT = [
        'name' => '', 'equipment_type' => 'bodyweight', 'tracking_mode' => 'reps', 'load_convention' => 'bodyweight',
        'instructions' => null, 'common_mistakes' => null, 'primary' => [], 'secondary' => [],
    ];

    #[Locked]
    public int $ownerId;

    public array $filterInput = ExerciseCatalogSearch::DEFAULTS;

    #[Locked]
    public array $filters = ExerciseCatalogSearch::DEFAULTS;

    #[Locked]
    public bool $filtersPending = false;

    private bool $checkedFilters = false;

    public array $draft = self::EMPTY_DRAFT;

    #[Locked]
    public bool $formOpen = false;

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public ?string $editSnapshot = null;

    #[Locked]
    public ?int $detailsId = null;

    #[Locked]
    public ?array $pendingArchive = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', Exercise::class);
        $this->ownerId = Auth::id();
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    public function updatedFilterInput(): void
    {
        $this->owner();
        if ($this->checkedFilters) {
            return;
        }

        $this->checkedFilters = true;
        $this->filtersPending = true;
        $validated = $this->validate(ExerciseCatalogSearch::rules(true), attributes: ExerciseCatalogSearch::attributes());
        $filters = ExerciseCatalogSearch::normalize($validated['filterInput']);
        $this->filtersPending = false;
        if ($filters === $this->filters) {
            return;
        }

        $this->filters = $filters;
        $this->resetPage();
        unset($this->results);
    }

    public function resetFilters(): void
    {
        $this->owner();
        $this->filterInput = $this->filters = ExerciseCatalogSearch::DEFAULTS;
        $this->filtersPending = false;
        $this->resetValidation(['filterInput', 'filterInput.*']);
        $this->resetPage();
        unset($this->results);
    }

    /** @return LengthAwarePaginator<int, Exercise> */
    #[Computed]
    public function results(): LengthAwarePaginator
    {
        return ExerciseCatalogSearch::paginate($this->owner(), $this->filters);
    }

    public function showDetails(int $id): void
    {
        $this->find($id, 'view');
        $this->detailsId = $id;
        Flux::modal('exercise-details')->show();
    }

    #[Computed]
    public function selectedExercise(): ?Exercise
    {
        return $this->detailsId === null ? null : $this->find($this->detailsId, 'view');
    }

    public function closeDetails(): void
    {
        $this->owner();
        $this->detailsId = null;
    }

    public function newExercise(): void
    {
        $this->owner();
        Gate::authorize('create', Exercise::class);
        $this->editingId = null;
        $this->editSnapshot = null;
        $this->draft = self::EMPTY_DRAFT;
        $this->openForm();
    }

    public function editExercise(int $id): void
    {
        $exercise = $this->find($id, 'update');
        $this->editingId = $exercise->id;
        $this->editSnapshot = $exercise->snapshot();
        $this->draft = [
            ...$exercise->only(['name', 'equipment_type', 'tracking_mode', 'load_convention', 'instructions', 'common_mistakes']),
            'primary' => $exercise->muscles->where('role', 'primary')->pluck('muscle_key')->values()->all(),
            'secondary' => $exercise->muscles->where('role', 'secondary')->pluck('muscle_key')->values()->all(),
        ];
        $this->openForm();
    }

    public function updatedDraft(mixed $value, ?string $key): void
    {
        if ($key === 'equipment_type' && is_string($value) && isset(ExerciseClassification::EQUIPMENT[$value])) {
            $this->draft = [...$this->draft, ...ExerciseClassification::suggested($value)];
        }
        if ($key === 'tracking_mode' && is_string($value) && isset(ExerciseClassification::TRACKING[$value])) {
            $equipment = $this->draft['equipment_type'] ?? '';
            $default = is_string($equipment) ? ExerciseClassification::suggested($equipment)['load_convention'] : null;
            $this->draft['load_convention'] = match ($value) {
                'reps' => $equipment === 'bodyweight' ? 'bodyweight' : null,
                'weight_reps' => $equipment === 'bodyweight' ? 'added_weight' : $default,
                default => null,
            };
        }
    }

    public function closeForm(): void
    {
        $this->owner();
        $this->formOpen = false;
    }

    public function saveExercise(ManageExercise $action): void
    {
        $user = $this->owner();
        abort_unless($this->formOpen, 404);
        $action->save($user, $this->draft, $this->editingId, $this->editSnapshot);
        $this->formOpen = false;
        $this->refreshResults();
        Flux::modal('exercise-form')->close();
        Flux::toast(variant: 'success', text: __('Exercise saved.'));
    }

    public function confirmArchive(int $id): void
    {
        $exercise = $this->find($id, 'archive');
        $this->resetValidation();
        $this->pendingArchive = ['id' => $id, 'snapshot' => $exercise->snapshot(), 'name' => $exercise->name];
        Flux::modal('archive-exercise')->show();
    }

    public function archiveExercise(ManageExercise $action): void
    {
        $user = $this->owner();
        abort_if($this->pendingArchive === null, 404);
        $action->archive($user, $this->pendingArchive['id'], $this->pendingArchive['snapshot']);
        $this->pendingArchive = null;
        $this->refreshResults();
        Flux::modal('archive-exercise')->close();
        Flux::toast(variant: 'success', text: __('Exercise archived.'));
    }

    public function closeArchive(): void
    {
        $this->owner();
        $this->pendingArchive = null;
    }

    public function restoreExercise(int $id, ManageExercise $action): void
    {
        $action->restore($this->owner(), $id);
        $this->refreshResults();
        Flux::toast(variant: 'success', text: __('Exercise restored.'));
    }

    private function openForm(): void
    {
        $this->resetValidation();
        $this->formOpen = true;
        Flux::modal('exercise-form')->show();
    }

    private function refreshResults(): void
    {
        unset($this->results, $this->selectedExercise);
        if ($this->getPage() > 1 && $this->getPage() > $this->results->lastPage()) {
            $this->setPage($this->results->lastPage());
            unset($this->results);
        }
    }

    private function find(int $id, string $ability): Exercise
    {
        $exercise = Exercise::query()->readableBy($this->owner())->with('muscles')->findOrFail($id);
        Gate::authorize($ability, $exercise);

        return $exercise;
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', Exercise::class);
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId, 403);

        return $user;
    }
};
