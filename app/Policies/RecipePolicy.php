<?php

namespace App\Policies;

use App\Models\Recipe;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class RecipePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('access-fitness');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, Recipe $recipe): Response
    {
        return $this->viewAny($user) && $recipe->user_id === $user->id
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, Recipe $recipe): Response
    {
        $access = $this->view($user, $recipe);

        return $access->allowed() && $recipe->archived_at !== null ? Response::deny() : $access;
    }
}
