<?php

namespace App\Policies;

use App\Models\Supplement;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class SupplementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('access-fitness');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, Supplement $supplement): Response
    {
        return $this->viewAny($user) && $supplement->user_id === $user->id
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, Supplement $supplement): Response
    {
        $access = $this->view($user, $supplement);

        return $access->allowed() && $supplement->archived_at !== null
            ? Response::deny(__('Restore this supplement before editing it.')) : $access;
    }

    public function manageStatus(User $user, Supplement $supplement): Response
    {
        return $this->view($user, $supplement);
    }

    public function recordIntake(User $user, Supplement $supplement): Response
    {
        $access = $this->view($user, $supplement);

        return $access->allowed() && $supplement->archived_at !== null
            ? Response::deny(__('Archived supplements are read-only.')) : $access;
    }
}
