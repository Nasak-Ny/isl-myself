<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WorkoutSession;
use Illuminate\Auth\Access\Response;

class WorkoutSessionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('access-fitness');
    }

    public function view(User $user, WorkoutSession $session): Response
    {
        return $this->viewAny($user) && $session->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function update(User $user, WorkoutSession $session): Response
    {
        $access = $this->view($user, $session);

        return $access->allowed() && $session->status !== 'active' ? Response::deny() : $access;
    }

    public function correct(User $user, WorkoutSession $session): Response
    {
        $access = $this->view($user, $session);

        return $access->allowed() && $session->status !== 'completed' ? Response::deny() : $access;
    }

    public function delete(User $user, WorkoutSession $session): Response
    {
        $access = $this->view($user, $session);

        return $access->allowed() && ! in_array($session->status, ['completed', 'cancelled'], true) ? Response::deny() : $access;
    }
}
