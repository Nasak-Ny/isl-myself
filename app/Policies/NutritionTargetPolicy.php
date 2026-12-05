<?php

namespace App\Policies;

use App\Models\NutritionTarget;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class NutritionTargetPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('access-fitness');
    }

    public function view(User $user, NutritionTarget $target): Response
    {
        return $this->viewAny($user) && $target->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }
}
