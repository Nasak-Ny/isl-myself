<?php

namespace App\Policies;

use App\Models\RecoveryEntry;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class RecoveryEntryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('access-fitness');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, RecoveryEntry $entry): Response
    {
        return $this->viewAny($user) && $entry->user_id === $user->id
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, RecoveryEntry $entry): Response
    {
        return $this->view($user, $entry);
    }

    public function delete(User $user, RecoveryEntry $entry): Response
    {
        return $this->view($user, $entry);
    }
}
