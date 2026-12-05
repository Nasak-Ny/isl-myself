<?php

namespace App\Policies;

use App\Models\FoodDiaryEntry;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class FoodDiaryEntryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('access-fitness');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, FoodDiaryEntry $entry): Response
    {
        return $this->viewAny($user) && $entry->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function update(User $user, FoodDiaryEntry $entry): Response
    {
        return $this->view($user, $entry);
    }

    public function delete(User $user, FoodDiaryEntry $entry): Response
    {
        return $this->update($user, $entry);
    }
}
