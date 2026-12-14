<?php

use App\Actions\ManageRecoveryEntry;
use App\Models\RecoveryEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Recovery')] class extends Component
{
    #[Locked]
    public int $ownerId;

    #[Locked]
    public string $recoveryDate;

    /** @var array<string, mixed> */
    public array $draft = [];

    /** @var array{id: ?int, revision: ?int, property: string, values: array<string, mixed>}|null */
    #[Locked]
    public ?array $editorBaseline = null;

    /** @var array{id: int, revision: int}|null */
    #[Locked]
    public ?array $pendingRemoval = null;

    public function mount(ManageRecoveryEntry $action): void
    {
        Gate::authorize('viewAny', RecoveryEntry::class);
        $this->ownerId = Auth::user()->id;
        $this->recoveryDate = $this->today;
        $requested = request()->query('date');
        if ($requested !== null) {
            try {
                $date = $action->validateDate($requested);
                if ($date <= $this->today || $this->owner()->recoveryEntries()->where('recovery_date', $date)->exists()) {
                    $this->recoveryDate = $date;
                } else {
                    $this->addError('recoveryDate', __('Choose today or an earlier date.'));
                }
            } catch (ValidationException $exception) {
                $this->setErrorBag($exception->errors());
            }
        }

        if ($this->entry === null && Gate::allows('create', RecoveryEntry::class)) {
            $this->openEditor();
        } elseif ($this->entry !== null && request()->query('edit') === '1' && $this->getErrorBag()->isEmpty()) {
            $this->openEditor();
        }
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    #[Computed]
    public function today(): string
    {
        return $this->owner()->preferences->localDate()->toDateString();
    }

    #[Computed]
    public function day(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->recoveryDate);
    }

    #[Computed]
    public function entry(): ?RecoveryEntry
    {
        $entry = $this->owner()->recoveryEntries()->where('recovery_date', $this->recoveryDate)->first();
        if ($entry !== null) {
            Gate::authorize('view', $entry);
        }

        return $entry;
    }

    public function editEntry(): void
    {
        $this->owner();
        abort_if($this->editorBaseline !== null || $this->pendingRemoval !== null, 409);
        $this->openEditor();
        $this->dispatch('recovery-focus', id: 'recovery-hours');
    }

    public function saveEntry(ManageRecoveryEntry $action): void
    {
        $owner = $this->owner();
        $baseline = $this->editorBaseline;
        abort_if($baseline === null, 404);

        $action->save($owner, $this->recoveryDate, $this->draft, $baseline['id'], $baseline['revision']);
        unset($this->entry);
        $this->closeForm();
        Flux::toast(variant: 'success', text: __('Recovery check-in saved.'));
    }

    public function closeForm(): void
    {
        $this->owner();
        $this->editorBaseline = null;
        $this->draft = [];
        $this->resetValidation(['draft', 'draft.*', 'entry']);
        $this->dispatch('recovery-focus', id: 'recovery-edit');
    }

    public function confirmRemoval(): void
    {
        $this->owner();
        abort_if($this->editorBaseline !== null, 409);
        $entry = $this->entry;
        abort_if($entry === null, 404);
        Gate::authorize('delete', $entry);
        $this->pendingRemoval = ['id' => $entry->id, 'revision' => $entry->revision];
        $this->resetValidation('removal');
        Flux::modal('remove-recovery-entry')->show();
    }

    public function removeEntry(ManageRecoveryEntry $action): void
    {
        $owner = $this->owner();
        $pending = $this->pendingRemoval;
        abort_if($pending === null, 404);

        $action->remove($owner, $pending['id'], $pending['revision']);
        unset($this->entry);
        $this->cancelRemoval();
        Flux::modal('remove-recovery-entry')->close();
        Flux::toast(variant: 'success', text: __('Recovery check-in deleted.'));
        $this->dispatch('recovery-focus', id: 'recovery-edit');
    }

    public function cancelRemoval(): void
    {
        $this->owner();
        $this->pendingRemoval = null;
        $this->resetValidation('removal');
    }

    private function openEditor(): void
    {
        $entry = $this->entry;
        if ($entry === null) {
            Gate::authorize('create', RecoveryEntry::class);
            if ($this->recoveryDate > $this->today) {
                $this->addError('recoveryDate', __('Choose today or an earlier date.'));

                return;
            }
        } else {
            Gate::authorize('update', $entry);
        }

        $duration = $entry?->sleep_duration_seconds;
        $minutes = $duration === null ? null : intdiv($duration, 60) % 60;
        $this->draft = [
            'hours' => $duration === 0 || $duration >= 3600 ? intdiv($duration, 3600) : null,
            'minutes' => $minutes === 0 ? null : $minutes,
            'sleep_quality' => $entry?->sleep_quality,
            'energy' => $entry?->energy,
            'muscle_soreness' => $entry?->muscle_soreness,
            'notes' => $entry?->notes,
        ];
        $this->editorBaseline = ['id' => $entry?->id, 'revision' => $entry?->revision, 'property' => 'draft', 'values' => $this->draft];
        $this->resetValidation(['draft', 'draft.*', 'entry']);
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', RecoveryEntry::class);
        $owner = Auth::user();
        abort_unless($owner->id === $this->ownerId, 403);

        return $owner;
    }
};
