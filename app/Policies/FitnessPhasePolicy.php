<?php

namespace App\Policies;

use App\Models\FitnessPhase;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class FitnessPhasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('access-fitness');
    }

    public function view(User $user, FitnessPhase $phase): Response
    {
        return $phase->user_id === $user->id && $this->viewAny($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, FitnessPhase $phase): Response
    {
        $access = $this->view($user, $phase);

        return $access->allowed() && ! $phase->isActive() ? Response::deny() : $access;
    }
}
