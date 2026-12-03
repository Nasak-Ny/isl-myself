<?php

namespace App\Policies;

use App\Models\Exercise;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ExercisePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('access-fitness');
    }

    public function view(User $user, Exercise $exercise): Response
    {
        return $this->viewAny($user) && ($exercise->user_id === $user->id || ($exercise->isShared() && $exercise->archived_at === null))
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function viewHistory(User $user, Exercise $exercise): Response
    {
        return $this->viewAny($user) && ($exercise->isShared() || $exercise->user_id === $user->id)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function update(User $user, Exercise $exercise): Response
    {
        $access = $this->own($user, $exercise);

        return $access->allowed() && $exercise->archived_at !== null ? Response::deny() : $access;
    }

    public function archive(User $user, Exercise $exercise): Response
    {
        return $this->update($user, $exercise);
    }

    public function restore(User $user, Exercise $exercise): Response
    {
        return $this->own($user, $exercise);
    }

    private function own(User $user, Exercise $exercise): Response
    {
        return $this->viewAny($user) && $exercise->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
