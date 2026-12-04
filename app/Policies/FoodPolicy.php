<?php

namespace App\Policies;

use App\Models\Food;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class FoodPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('access-fitness');
    }

    public function view(User $user, Food $food): Response
    {
        return $this->viewAny($user) && ($food->user_id === $user->id || ($food->isShared() && $food->archived_at === null))
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Food $food): Response
    {
        $access = $this->restore($user, $food);

        return $access->allowed() && $food->archived_at !== null ? Response::deny() : $access;
    }

    public function archive(User $user, Food $food): Response
    {
        return $this->update($user, $food);
    }

    public function restore(User $user, Food $food): Response
    {
        return $this->viewAny($user) && $food->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
