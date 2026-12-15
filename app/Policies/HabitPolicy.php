<?php

namespace App\Policies;

use App\Models\Habit;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class HabitPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('access-habits');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, Habit $habit): Response
    {
        return $this->viewAny($user) && $habit->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function update(User $user, Habit $habit): Response
    {
        $access = $this->view($user, $habit);

        return $access->allowed() && $habit->status === 'archived'
            ? Response::deny(__('Restore this habit before editing it.'))
            : $access;
    }

    public function manageStatus(User $user, Habit $habit): Response
    {
        return $this->view($user, $habit);
    }

    public function recordCompletion(User $user, Habit $habit): Response
    {
        return $this->view($user, $habit);
    }
}
