<?php

namespace App\Policies;

use App\Models\MealTemplate;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class MealTemplatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('access-fitness');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, MealTemplate $template): Response
    {
        return $this->viewAny($user) && $template->user_id === $user->id
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, MealTemplate $template): Response
    {
        $access = $this->view($user, $template);

        return $access->allowed() && $template->archived_at !== null ? Response::deny() : $access;
    }
}
