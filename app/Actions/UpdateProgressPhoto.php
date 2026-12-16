<?php

namespace App\Actions;

use App\Models\ProgressPhoto;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class UpdateProgressPhoto
{
    /** @param array<string, mixed> $input */
    public function update(User $actor, int $id, int $revision, array $input): void
    {
        DB::transaction(function () use ($actor, $id, $revision, $input): void {
            $owner = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless($owner->auth_version === $actor->auth_version, 403);
            $photo = $owner->progressPhotos()->lockForUpdate()->findOrFail($id);
            Gate::forUser($owner)->authorize('update', $photo);

            if ($photo->revision !== $revision) {
                throw ValidationException::withMessages(['photo' => __('This photo changed. Reload it before editing.')]);
            }

            $metadata = Validator::make($input, [
                'photo_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:'.$owner->preferences->localDate()->toDateString()],
                'angle' => ['required', Rule::in(ProgressPhoto::ANGLES)],
                'notes' => ['nullable', 'string', 'max:2000'],
            ])->validate();

            $photo->forceFill([
                'photo_date' => $metadata['photo_date'],
                'angle' => $metadata['angle'],
                'notes' => filled($metadata['notes'] ?? null) ? trim($metadata['notes']) : null,
            ]);

            if ($photo->isDirty()) {
                $photo->revision++;
                if (! $photo->save()) {
                    throw new RuntimeException('The progress photo details did not commit.');
                }
            }
        }, attempts: 3);
    }
}
