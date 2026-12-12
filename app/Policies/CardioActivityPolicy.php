<?php

namespace App\Policies;

use App\Models\CardioActivity;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class CardioActivityPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('access-fitness');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, CardioActivity $activity): Response
    {
        return $this->viewAny($user) && $activity->user_id === $user->id
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, CardioActivity $activity): Response
    {
        return $this->view($user, $activity);
    }

    public function delete(User $user, CardioActivity $activity): Response
    {
        return $this->view($user, $activity);
    }
}
