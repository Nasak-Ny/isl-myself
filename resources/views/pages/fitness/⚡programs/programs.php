<?php

use App\Actions\ManageWorkoutProgram;
use App\Models\User;
use App\Models\WorkoutProgram;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Workout Programs')] class extends Component
{
    use WithPagination;

    private const FILTERS = ['search' => '', 'status' => 'active'];

    #[Locked]
    public int $ownerId;

    public array $filterInput = self::FILTERS;

    #[Locked]
    public array $filters = self::FILTERS;

    #[Locked]
    public bool $filtersPending = false;

    private bool $checkedFilters = false;

    public array $programDraft = ['name' => '', 'description' => null];

    #[Locked]
    public ?string $creationToken = null;

    #[Locked]
    public ?array $editorBaseline = null;

    #[Locked]
    public ?array $pending = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', WorkoutProgram::class);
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
        $validated = $this->validate([
            'filterInput' => ['required', 'array:search,status'],
            'filterInput.search' => ['nullable', 'string', 'max:120'],
            'filterInput.status' => ['required', 'string', Rule::in(['active', 'archived'])],
        ], attributes: [
            'filterInput' => __('Filters'), 'filterInput.search' => __('Search programs'), 'filterInput.status' => __('Status'),
        ])['filterInput'];

        $filters = ['search' => trim($validated['search'] ?? ''), 'status' => $validated['status']];
        $this->filtersPending = false;
        if ($filters !== $this->filters) {
            $this->filters = $filters;
            $this->resetPage();
            unset($this->programs);
        }
    }

    public function resetFilters(): void
    {
        $this->owner();
        $this->filterInput = $this->filters = self::FILTERS;
        $this->filtersPending = false;
        $this->resetValidation(['filterInput', 'filterInput.*']);
        $this->resetPage();
        unset($this->programs);
    }

    /** @return LengthAwarePaginator<int, WorkoutProgram> */
    #[Computed]
    public function programs(): LengthAwarePaginator
    {
        $query = $this->owner()->workoutPrograms()->withCount(['days', 'exerciseEntries']);
        if ($this->filters['status'] === 'archived') {
            $query->whereNotNull('archived_at');
        } else {
            $query->whereNull('archived_at');
        }

        if ($this->filters['search'] !== '') {
            $needle = '%'.strtr($this->filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->whereRaw("name LIKE ? ESCAPE '!'", [$needle]);
        }

        return $query->orderBy('name')->orderBy('id')->paginate(15);
    }

    public function newProgram(): void
    {
        $this->owner();
        Gate::authorize('create', WorkoutProgram::class);
        $this->resetValidation(['programDraft', 'programDraft.*']);
        $this->programDraft = ['name' => '', 'description' => null];
        $this->editorBaseline = ['property' => 'programDraft', 'values' => $this->programDraft];
        $this->creationToken = (string) Str::uuid();
        Flux::modal('new-program')->show();
    }

    public function closeCreation(): void
    {
        $this->owner();
        $this->creationToken = null;
        $this->editorBaseline = null;
        $this->reset('programDraft');
        $this->resetValidation(['programDraft', 'programDraft.*']);
        Flux::modal('new-program')->close();
    }

    public function createProgram(ManageWorkoutProgram $action): void
    {
        $user = $this->owner();
        abort_if($this->creationToken === null, 404);
        $program = $action->create($user, $this->programDraft, $this->creationToken);
        $this->closeCreation();
        $this->redirectRoute('fitness.programs.show', ['program' => $program], navigate: true);
    }

    public function confirmLifecycle(int $id, string $operation): void
    {
        abort_unless(in_array($operation, ['archive', 'duplicate'], true), 404);
        $program = $this->owner()->workoutPrograms()->findOrFail($id);
        Gate::authorize($operation === 'archive' ? 'update' : 'duplicate', $program);
        $this->resetValidation('program');
        $this->pending = [
            'id' => $id, 'revision' => $program->revision, 'name' => $program->name,
            'operation' => $operation, 'token' => (string) Str::uuid(),
        ];
        Flux::modal('program-lifecycle')->show();
    }

    public function closeLifecycle(): void
    {
        $this->owner();
        $this->pending = null;
    }

    public function runLifecycle(ManageWorkoutProgram $action): void
    {
        $user = $this->owner();
        $pending = $this->pending;
        abort_if($pending === null, 404);
        if ($pending['operation'] === 'duplicate') {
            $copy = $action->duplicate($user, $pending['id'], $pending['revision'], $pending['token']);
            $this->redirectRoute('fitness.programs.show', ['program' => $copy], navigate: true);

            return;
        }

        $action->archive($user, $pending['id'], $pending['revision']);
        $this->closeLifecycle();
        Flux::modal('program-lifecycle')->close();
        $this->refreshPrograms();
        Flux::toast(variant: 'success', text: __('Program archived.'));
    }

    public function restoreProgram(int $id, int $revision, ManageWorkoutProgram $action): void
    {
        $action->restore($this->owner(), $id, $revision);
        $this->refreshPrograms();
        Flux::toast(variant: 'success', text: __('Program restored.'));
    }

    private function refreshPrograms(): void
    {
        unset($this->programs);
        if ($this->getPage() > 1 && $this->getPage() > $this->programs->lastPage()) {
            $this->setPage($this->programs->lastPage());
            unset($this->programs);
        }
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', WorkoutProgram::class);
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId, 403);

        return $user;
    }
};
