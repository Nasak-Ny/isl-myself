<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WorkoutProgram;
use Illuminate\Auth\Access\Response;

class WorkoutProgramPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('access-fitness');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, WorkoutProgram $program): Response
    {
        return $this->viewAny($user) && $program->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function update(User $user, WorkoutProgram $program): Response
    {
        $access = $this->view($user, $program);

        return $access->allowed() && $program->archived_at !== null ? Response::deny() : $access;
    }

    public function restore(User $user, WorkoutProgram $program): Response
    {
        return $this->view($user, $program);
    }

    public function duplicate(User $user, WorkoutProgram $program): Response
    {
        return $this->view($user, $program);
    }
}
