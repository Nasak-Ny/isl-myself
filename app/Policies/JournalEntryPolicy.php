<?php

namespace App\Policies;

use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class JournalEntryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('access-journal');
    }

    public function view(User $user, JournalEntry $entry): Response
    {
        return $this->viewAny($user) && $entry->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, JournalEntry $entry): Response
    {
        return $this->view($user, $entry);
    }

    public function delete(User $user, JournalEntry $entry): Response
    {
        return $this->view($user, $entry);
    }
}
