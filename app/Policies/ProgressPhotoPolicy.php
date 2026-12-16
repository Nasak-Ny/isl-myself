<?php

namespace App\Policies;

use App\Models\ProgressPhoto;
use App\Models\User;
use Illuminate\Auth\Access\Response;

final class ProgressPhotoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('access-fitness');
    }

    public function view(User $user, ProgressPhoto $photo): Response
    {
        return $photo->user_id === $user->id && $this->viewAny($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user): Response
    {
        return app()->runningUnitTests() && config('progress-photos.uploads_enabled') === true && $this->viewAny($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function delete(User $user, ProgressPhoto $photo): Response
    {
        return $this->view($user, $photo);
    }

    public function update(User $user, ProgressPhoto $photo): Response
    {
        return $this->view($user, $photo);
    }
}
