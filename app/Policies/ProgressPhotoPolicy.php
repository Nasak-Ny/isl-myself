<?php

namespace App\Policies;

use App\Models\ProgressPhoto;
use App\Models\User;
use App\Support\AccountDeletionLedger;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Schema;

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
        if ((! app()->isLocal() && ! app()->runningUnitTests())
            || config('progress-photos.uploads_enabled') !== true || ! $this->viewAny($user)
            || ! Schema::hasTable(AccountDeletionLedger::TABLE)) {
            return Response::denyAsNotFound();
        }

        return $user->hasVerifiedEmail()
            ? Response::allow()
            : Response::deny(__('Verify your email before adding progress photos.'), 'verification-required');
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
