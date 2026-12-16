<?php

namespace App\Actions;

use App\Models\User;
use App\Support\ProgressPhotoFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class DeleteProgressPhoto
{
    public function delete(User $actor, int $id, int $revision): void
    {
        DB::transaction(function () use ($actor, $id, $revision): void {
            $owner = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless($owner->auth_version === $actor->auth_version, 403);
            $photo = $owner->progressPhotos()->lockForUpdate()->findOrFail($id);
            Gate::forUser($owner)->authorize('delete', $photo);
            if ($photo->revision !== $revision) {
                throw ValidationException::withMessages(['photo' => __('This photo changed. Reload it before deleting.')]);
            }

            DB::table(ProgressPhotoFiles::TASKS)->insert([
                'storage_key' => $photo->storage_key, 'kind' => 'purge', 'available_at' => now(),
            ]);
            if ($photo->delete() !== true) {
                throw new RuntimeException('The progress photo deletion did not commit.');
            }
        }, attempts: 3);
    }
}
