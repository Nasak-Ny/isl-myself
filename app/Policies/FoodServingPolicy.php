<?php

namespace App\Policies;

use App\Models\Food;
use App\Models\FoodServing;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class FoodServingPolicy
{
    public function viewAny(User $user, Food $food): bool
    {
        return $user->can('view', $food);
    }

    public function view(User $user, FoodServing $serving, Food $food): Response
    {
        $visible = $serving->user_id === $user->id
            || ($serving->user_id === null && $food->isShared() && $serving->archived_at === null);

        return $serving->food_id === $food->id && $visible && $this->viewAny($user, $food)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user, Food $food): bool
    {
        return $this->viewAny($user, $food) && $food->archived_at === null;
    }

    public function update(User $user, FoodServing $serving, Food $food): Response
    {
        $access = $this->restore($user, $serving, $food);

        return $access->allowed() && $serving->archived_at !== null ? Response::deny() : $access;
    }

    public function archive(User $user, FoodServing $serving, Food $food): Response
    {
        return $this->update($user, $serving, $food);
    }

    public function restore(User $user, FoodServing $serving, Food $food): Response
    {
        $access = $this->view($user, $serving, $food);
        if ($access->denied() || $serving->user_id !== $user->id) {
            return Response::denyAsNotFound();
        }

        return $food->archived_at === null ? Response::allow() : Response::deny();
    }
}
