<?php

use App\Actions\ManageSupplement;
use App\Models\Supplement;
use App\Models\SupplementScheduleWindow;
use App\Models\User;
use Carbon\CarbonImmutable;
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

new #[Title('Manage supplements')] class extends Component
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

    public array $draft = [];

    #[Locked]
    public ?array $editorBaseline = null;

    #[Locked]
    public ?array $pendingArchive = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', Supplement::class);
        $this->ownerId = Auth::id();
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    #[Computed]
    public function clock(): CarbonImmutable
    {
        return now()->toImmutable();
    }

    /** @return LengthAwarePaginator<int, Supplement> */
    #[Computed]
    public function supplements(): LengthAwarePaginator
    {
        $query = $this->owner()->supplements()->orderBy('name')->orderBy('id');
        if ($this->appliedStatus === 'archived') {
            $query->whereNotNull('archived_at');
        } else {
            $earliest = $this->clock->subDays(2)->toDateString();
            $query->whereNull('archived_at')->with([
                'scheduleWindows' => fn ($windows) => $windows->where(fn ($dates) => $dates->whereNull('ends_on')->orWhere('ends_on', '>', $earliest))->orderBy('id'),
            ]);
        }

        if ($this->appliedSearch !== '') {
            $needle = '%'.mb_strtolower(strtr($this->appliedSearch, ['!' => '!!', '%' => '!%', '_' => '!_'])).'%';
            $query->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$needle]);
        }

        return $query->paginate(12);
    }

    public function updatedSearch(): void
    {
        $this->owner();
        $this->appliedSearch = trim($this->validate(['search' => ['nullable', 'string', 'max:'.Supplement::NAME_LIMIT]])['search'] ?? '');
        $this->refreshList();
    }

    public function updatedStatus(): void
    {
        $this->owner();
        $this->appliedStatus = $this->validate(['status' => ['required', 'string', Rule::in(['current', 'archived'])]])['status'];
        $this->refreshList();
    }

    public function clearFilters(): void
    {
        $this->owner();
        $this->reset(['search', 'status', 'appliedSearch', 'appliedStatus']);
        $this->resetValidation(['search', 'status']);
        $this->refreshList();
    }

    public function newSupplement(): void
    {
        $this->owner();
        Gate::authorize('create', Supplement::class);
        $this->openEditor();
    }

    public function editSupplement(int $id): void
    {
        $supplement = $this->owner()->supplements()->withExists(['intakes', 'scheduleWindows'])->findOrFail($id);
        Gate::authorize('update', $supplement);
        $this->openEditor($supplement);
    }

    public function addSlot(): void
    {
        $this->owner();
        abort_if($this->editorBaseline === null, 404);
        if (! is_array($this->draft['slots'] ?? null) || count($this->draft['slots']) >= SupplementScheduleWindow::LIMIT) {
            return;
        }
        $this->draft['slots'][(string) Str::uuid()] = [
            'slot_key' => null, 'label' => '', 'mode' => 'daily',
            'weekdays' => array_fill_keys(array_keys(SupplementScheduleWindow::WEEKDAYS), false),
            'amount' => $this->draft['default_amount'] ?? '',
        ];
    }

    public function removeSlot(string $key): void
    {
        $this->owner();
        abort_if($this->editorBaseline === null, 404);
        if (is_array($this->draft['slots'] ?? null)) {
            unset($this->draft['slots'][$key]);
        }
        $this->resetValidation(['draft.slots', "draft.slots.$key.*"]);
    }

    public function saveSupplement(ManageSupplement $action): void
    {
        $owner = $this->owner();
        $baseline = $this->editorBaseline;
        abort_if($baseline === null, 404);
        $action->save($owner, $this->draft, $baseline['id'], $baseline['revision'], $baseline['token']);
        $this->closeEditor();
        $this->refreshList();
        Flux::toast(variant: 'success', text: __('Supplement saved.'));
    }

    public function closeEditor(): void
    {
        $this->owner();
        $this->editorBaseline = null;
        $this->draft = [];
        $this->resetValidation(['draft', 'draft.*', 'supplement', 'statusAction']);
        Flux::modal('edit-supplement')->close();
    }

    public function changeStatus(int $id, int $revision, string $transition, ManageSupplement $action): void
    {
        $owner = $this->owner();
        abort_if($this->editorBaseline !== null || $this->pendingArchive !== null, 409);
        abort_unless(in_array($transition, ['pause', 'resume', 'restore'], true), 422);
        $this->resetValidation('statusAction');
        $action->changeStatus($owner, $id, $revision, $transition);
        $this->refreshList();
        Flux::toast(variant: 'success', text: $transition === 'restore' ? __('Supplement restored.') : __('Supplement schedule updated.'));
    }

    public function confirmArchive(int $id, int $revision): void
    {
        $supplement = $this->owner()->supplements()->findOrFail($id);
        Gate::authorize('manageStatus', $supplement);
        abort_if($this->editorBaseline !== null || $this->pendingArchive !== null, 409);
        $this->resetValidation('statusAction');
        if ($supplement->revision !== $revision || $supplement->archived_at !== null) {
            $this->addError('statusAction', __('This supplement changed elsewhere. Reopen it to review the latest version.'));

            return;
        }

        $this->pendingArchive = ['id' => $id, 'revision' => $revision, 'name' => $supplement->name];
        Flux::modal('archive-supplement')->show();
    }

    public function archiveSupplement(ManageSupplement $action): void
    {
        $owner = $this->owner();
        $pending = $this->pendingArchive;
        abort_if($pending === null, 404);
        $action->changeStatus($owner, $pending['id'], $pending['revision'], 'archive');
        $this->cancelArchive();
        Flux::modal('archive-supplement')->close();
        $this->refreshList();
        Flux::toast(variant: 'success', text: __('Supplement archived.'));
    }

    public function cancelArchive(): void
    {
        $this->owner();
        $this->pendingArchive = null;
        $this->resetValidation('statusAction');
    }

    private function openEditor(?Supplement $supplement = null): void
    {
        abort_if($this->editorBaseline !== null || $this->pendingArchive !== null, 409);
        $windows = $supplement?->scheduleWindows()->whereNull('ends_on')->orderBy('id')->get();
        $weekdays = array_fill_keys(array_keys(SupplementScheduleWindow::WEEKDAYS), false);
        $this->draft = [
            'name' => $supplement?->name ?? '', 'unit' => $supplement?->unit ?? '',
            'default_amount' => $supplement === null ? '' : Supplement::formatAmount($supplement->default_amount),
            'slots' => $windows?->mapWithKeys(fn (SupplementScheduleWindow $window): array => [$window->slot_key => [
                'slot_key' => $window->slot_key, 'label' => $window->label, 'mode' => $window->weekdays === null ? 'daily' : 'weekdays',
                'weekdays' => array_replace($weekdays, array_fill_keys($window->weekdays ?? [], true)), 'amount' => Supplement::formatAmount($window->amount),
            ]])->all() ?? [],
        ];
        $this->editorBaseline = [
            'id' => $supplement?->id, 'revision' => $supplement?->revision,
            'token' => $supplement === null ? (string) Str::uuid() : null,
            'hasSchedule' => $supplement?->schedule_windows_exists ?? false,
            'unitLocked' => $supplement !== null && ($supplement->unit_locked || $supplement->intakes_exists || $supplement->schedule_windows_exists),
            'property' => 'draft', 'values' => $this->draft,
        ];
        $this->resetValidation(['draft', 'draft.*', 'supplement', 'statusAction']);
        Flux::modal('edit-supplement')->show();
    }

    private function refreshList(): void
    {
        $this->resetPage();
        unset($this->supplements);
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', Supplement::class);
        $owner = Auth::user();
        abort_unless($owner->id === $this->ownerId, 403);

        return $owner;
    }
};
