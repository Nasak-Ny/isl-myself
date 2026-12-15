<?php

use App\Actions\ManageHabit;
use App\Models\Habit;
use App\Models\HabitScheduleWindow;
use App\Models\User;
use App\Support\HabitCalendar;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Manage habits')] class extends Component
{
    use WithPagination;

    #[Locked]
    public int $ownerId;

    public mixed $search = '';

    public mixed $status = 'current';

    #[Locked]
    public string $appliedSearch = '';

    #[Locked]
    public string $appliedStatus = 'current';

    /** @var array<string, mixed> */
    public array $draft = [];

    /** @var array{id: ?int, revision: ?int, token: ?string, property: string, values: array<string, mixed>}|null */
    #[Locked]
    public ?array $editorBaseline = null;

    /** @var array{id: int, revision: int, name: string}|null */
    #[Locked]
    public ?array $pendingArchive = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', Habit::class);
        $this->ownerId = Auth::id();
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    public function updatedSearch(): void
    {
        $this->owner();
        $search = trim($this->validate(['search' => ['nullable', 'string', 'max:'.Habit::NAME_LIMIT]])['search'] ?? '');
        if ($search !== $this->appliedSearch) {
            $this->appliedSearch = $search;
            $this->resetPage();
            unset($this->habits);
        }
    }

    public function updatedStatus(): void
    {
        $this->owner();
        $status = $this->validate(['status' => ['required', 'string', Rule::in(['current', ...array_keys(Habit::STATUSES)])]])['status'];
        if ($status !== $this->appliedStatus) {
            $this->appliedStatus = $status;
            $this->resetPage();
            unset($this->habits);
        }
    }

    public function clearFilters(): void
    {
        $this->owner();
        $this->reset(['search', 'status', 'appliedSearch', 'appliedStatus']);
        $this->resetValidation(['search', 'status']);
        $this->resetPage();
        unset($this->habits);
    }

    #[Computed]
    public function clock(): CarbonImmutable
    {
        return HabitCalendar::now();
    }

    /** @return LengthAwarePaginator<int, Habit> */
    #[Computed]
    public function habits(): LengthAwarePaginator
    {
        $status = $this->appliedStatus;
        $query = $this->owner()->habits()->with('lastStartedSchedule');
        if ($status === 'current') {
            $query->whereIn('status', ['active', 'paused']);
        } else {
            $query->where('status', $status);
        }
        if ($status !== 'archived') {
            $query->with(['scheduleWindows' => fn ($windows) => $windows->unendedAt($this->clock->subDays(8))->oldest('starts_at')->oldest('id')]);
        }
        if ($this->appliedSearch !== '') {
            $needle = '%'.mb_strtolower(strtr($this->appliedSearch, ['!' => '!!', '%' => '!%', '_' => '!_'])).'%';
            $query->where(fn (Builder $matches) => $matches->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$needle])
                ->orWhereRaw("LOWER(category) LIKE ? ESCAPE '!'", [$needle]));
        }

        return $query->orderBy('name')->orderBy('id')->paginate(12);
    }

    public function newHabit(): void
    {
        $this->owner();
        Gate::authorize('create', Habit::class);
        $this->openEditor();
    }

    public function editHabit(int $id): void
    {
        $habit = $this->owner()->habits()->findOrFail($id);
        Gate::authorize('update', $habit);
        $this->openEditor($habit);
    }

    public function updatedDraftMode(): void
    {
        $this->owner();
        if ($this->editorBaseline === null) {
            return;
        }

        foreach (['weekdays', 'weekly_target'] as $field) {
            if ($this->draft['mode'] !== $field) {
                $this->draft[$field] = $this->editorBaseline['values'][$field];
            }
        }
    }

    public function saveHabit(ManageHabit $action): void
    {
        $owner = $this->owner();
        $baseline = $this->editorBaseline;
        abort_if($baseline === null, 404);
        $action->save($owner, $this->draft, $baseline['id'], $baseline['revision'], $baseline['token']);
        $this->closeEditor();
        unset($this->habits);
        Flux::toast(variant: 'success', text: __('Habit saved.'));
    }

    public function closeEditor(): void
    {
        $this->owner();
        $this->editorBaseline = null;
        $this->draft = [];
        $this->resetValidation(['draft', 'draft.*', 'habit']);
        Flux::modal('edit-habit')->close();
    }

    public function changeStatus(int $id, int $revision, string $status, ManageHabit $action): void
    {
        $owner = $this->owner();
        abort_if($this->editorBaseline !== null || $this->pendingArchive !== null, 409);
        abort_unless(in_array($status, ['active', 'paused'], true), 422);
        $this->resetValidation('statusAction');
        $action->changeStatus($owner, $id, $revision, $status);
        $this->refreshHabits();
        Flux::toast(variant: 'success', text: $status === 'paused' ? __('Habit paused.') : __('Habit is active.'));
    }

    public function confirmArchive(int $id, int $revision): void
    {
        $habit = $this->owner()->habits()->findOrFail($id);
        Gate::authorize('manageStatus', $habit);
        abort_if($this->editorBaseline !== null || $this->pendingArchive !== null, 409);
        $this->resetValidation('statusAction');
        if ($habit->revision !== $revision || $habit->status === 'archived') {
            $this->addError('statusAction', __('This habit changed elsewhere. Reopen it to review the latest version.'));

            return;
        }

        $this->pendingArchive = ['id' => $habit->id, 'revision' => $revision, 'name' => $habit->name];
        Flux::modal('archive-habit')->show();
    }

    public function archiveHabit(ManageHabit $action): void
    {
        $owner = $this->owner();
        $pending = $this->pendingArchive;
        abort_if($pending === null, 404);
        $action->changeStatus($owner, $pending['id'], $pending['revision'], 'archived');
        $this->cancelArchive();
        Flux::modal('archive-habit')->close();
        $this->refreshHabits();
        Flux::toast(variant: 'success', text: __('Habit archived.'));
    }

    public function cancelArchive(): void
    {
        $this->owner();
        $this->pendingArchive = null;
        $this->resetValidation('statusAction');
    }

    private function openEditor(?Habit $habit = null): void
    {
        abort_if($this->editorBaseline !== null || $this->pendingArchive !== null, 409);
        $schedule = $habit?->scheduleWindows()->unendedAt($this->clock)->latest('starts_at')->latest('id')->firstOrFail();
        $weekdays = array_fill_keys(array_keys(HabitScheduleWindow::WEEKDAYS), false);
        foreach ($schedule?->weekdays ?? [] as $day) {
            $weekdays[$day] = true;
        }
        $this->draft = [
            'name' => $habit?->name ?? '',
            'description' => $habit?->description ?? '',
            'category' => $habit?->category ?? '',
            'mode' => $schedule?->mode ?? 'daily',
            'weekdays' => $weekdays,
            'weekly_target' => $schedule?->weekly_target ?? '',
        ];
        $this->editorBaseline = [
            'id' => $habit?->id, 'revision' => $habit?->revision, 'token' => $habit === null ? (string) Str::uuid() : null,
            'property' => 'draft', 'values' => $this->draft,
        ];
        $this->resetValidation(['draft', 'draft.*', 'habit']);
        Flux::modal('edit-habit')->show();
    }

    private function refreshHabits(): void
    {
        $this->resetPage();
        unset($this->habits);
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', Habit::class);
        $owner = Auth::user();
        abort_unless($owner->id === $this->ownerId, 403);

        return $owner;
    }
};
