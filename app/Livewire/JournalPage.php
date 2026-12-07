<?php

namespace App\Livewire;

use App\Actions\ManageJournalEntry;
use App\Models\JournalEntry;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

abstract class JournalPage extends Component
{
    #[Locked]
    public int $ownerId;

    /** @var array{id: int, revision: int, date: string}|null */
    #[Locked]
    public ?array $pendingRemoval = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', JournalEntry::class);
        $this->ownerId = Auth::user()->id;
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    public function confirmRemoval(int $id): void
    {
        $entry = $this->owner()->journalEntries()->findOrFail($id, ['id', 'user_id', 'journal_date', 'revision']);
        Gate::authorize('delete', $entry);
        $this->resetValidation('removal');
        $this->pendingRemoval = ['id' => $entry->id, 'revision' => $entry->revision, 'date' => $entry->journal_date->toDateString()];

        Flux::modal('remove-journal-entry')->show();
    }

    public function removeEntry(ManageJournalEntry $action): void
    {
        $owner = $this->owner();
        $pending = $this->pendingRemoval;
        abort_if($pending === null, 404);

        $action->remove($owner, $pending['id'], $pending['revision']);
        $this->pendingRemoval = null;
        $this->refreshEntries();
        Flux::modal('remove-journal-entry')->close();
        Flux::toast(variant: 'success', text: __('Journal entry deleted.'));
    }

    public function cancelRemoval(): void
    {
        $this->owner();
        $this->pendingRemoval = null;
        $this->resetValidation('removal');
    }

    protected function owner(): User
    {
        Gate::authorize('viewAny', JournalEntry::class);
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId, 403);

        return $user;
    }

    abstract protected function refreshEntries(): void;
}
