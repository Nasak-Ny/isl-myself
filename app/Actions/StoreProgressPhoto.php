<?php

namespace App\Actions;

use App\Models\ProgressPhoto;
use App\Models\User;
use App\Support\ProgressPhotoFiles;
use App\Support\ProgressPhotoImage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

final class StoreProgressPhoto
{
    public function __construct(private ProgressPhotoImage $images, private ProgressPhotoFiles $files) {}

    /** @param array<string, mixed> $input */
    public function store(User $actor, array $input): ProgressPhoto
    {
        Gate::forUser($actor)->authorize('create', ProgressPhoto::class);
        $validator = Validator::make($input, [
            'photo' => ['bail', 'required', 'file', 'max:'.ProgressPhotoImage::MAX_KIB],
            'photo_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'angle' => ['required', Rule::in(ProgressPhoto::ANGLES)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'submission_token' => ['required', 'uuid'],
        ]);
        $validated = $validator->safe();
        $file = $validated['photo'];
        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages(['photo' => __('The uploaded photo could not be read.')]);
        }

        $ownerLock = $this->files->lockOwner($actor->id);
        if ($ownerLock === null) {
            throw new HttpException(409, __('Another photo upload is in progress.'));
        }

        try {
            return $this->storeWhileLocked(
                $actor,
                $file,
                $validated->string('photo_date')->toString(),
                $validated->string('angle')->toString(),
                $validated->missing('notes') || $validated['notes'] === null ? null : $validated->string('notes')->toString(),
                strtolower($validated->string('submission_token')->toString()),
            );
        } finally {
            fclose($ownerLock);
        }
    }

    private function storeWhileLocked(User $actor, UploadedFile $file, string $date, string $angle, ?string $notes, string $token): ProgressPhoto
    {
        $digest = @hash_file('sha256', $file->getPathname());
        if ($digest === false) {
            throw ValidationException::withMessages(['photo' => __('The uploaded photo could not be read.')]);
        }
        $fingerprint = hash('sha256', json_encode([$date, $angle, $notes, $digest], JSON_THROW_ON_ERROR));

        if ($actor->progressPhotos()->useWritePdo()->where('submission_token', $token)->exists()) {
            return DB::transaction(function () use ($actor, $token, $fingerprint): ProgressPhoto {
                $owner = $this->authorizedOwnerForUpdate($actor);
                $existing = $owner->progressPhotos()->where('submission_token', $token)->firstOrFail();
                if (! hash_equals($existing->submission_hash, $fingerprint)) {
                    throw ValidationException::withMessages(['submission_token' => __('This upload token was already used for another submission.')]);
                }

                return $existing;
            });
        }

        $key = bin2hex(random_bytes(16));
        $generationLock = $this->files->lockGeneration($key);
        if ($generationLock === null) {
            throw new HttpException(409, __('Photo storage is busy. Please try again.'));
        }

        try {
            DB::table(ProgressPhotoFiles::TASKS)->insert([
                'storage_key' => $key, 'kind' => 'staging', 'available_at' => now()->addHours(24),
            ]);

            $derivatives = $this->images->prepare($file);
            $this->files->stage($key, $derivatives);

            return DB::transaction(function () use ($actor, $date, $angle, $notes, $token, $fingerprint, $key, $derivatives): ProgressPhoto {
                $owner = $this->authorizedOwnerForUpdate($actor);
                if ($date > $owner->preferences->localDate()->toDateString()) {
                    throw ValidationException::withMessages(['photo_date' => __('The photo date cannot be in the future.')]);
                }

                $usage = $owner->progressPhotos()
                    ->selectRaw('COUNT(*) as photo_count, COALESCE(SUM(image_bytes + thumbnail_bytes), 0) as total_bytes')
                    ->toBase()->first();
                $image = $derivatives['image'];
                $thumbnail = $derivatives['thumbnail'];
                if ((int) $usage->photo_count >= config('progress-photos.max_photos')
                    || (int) $usage->total_bytes + $image['bytes'] + $thumbnail['bytes'] > config('progress-photos.max_bytes')) {
                    throw ValidationException::withMessages(['photo' => __('Your progress photo storage quota has been reached.')]);
                }

                $this->files->promote($key);
                $photo = $owner->progressPhotos()->make()->forceFill([
                    'photo_date' => $date, 'angle' => $angle, 'notes' => $notes,
                    'storage_key' => $key, 'submission_token' => $token, 'submission_hash' => $fingerprint,
                    'image_width' => $image['width'], 'image_height' => $image['height'], 'image_bytes' => $image['bytes'],
                    'thumbnail_width' => $thumbnail['width'], 'thumbnail_height' => $thumbnail['height'], 'thumbnail_bytes' => $thumbnail['bytes'],
                ]);
                if (! $photo->save()) {
                    throw new RuntimeException('The progress photo could not be saved.');
                }
                DB::table(ProgressPhotoFiles::TASKS)->where('storage_key', $key)->delete();

                return $photo;
            });
        } catch (Throwable $failure) {
            $committed = $this->reconcile($key);
            if ($committed !== null) {
                return $committed;
            }
            if ($failure instanceof ValidationException || $failure instanceof AuthorizationException
                || $failure instanceof ModelNotFoundException || $failure instanceof HttpException) {
                throw $failure;
            }

            Log::warning('A progress photo upload could not be completed.');

            throw new HttpException(503, __('The photo could not be saved. Please try again.'));
        } finally {
            fclose($generationLock);
        }
    }

    private function authorizedOwnerForUpdate(User $actor): User
    {
        $owner = User::query()->lockForUpdate()->findOrFail($actor->id);
        Gate::forUser($owner)->authorize('create', ProgressPhoto::class);
        abort_unless($owner->auth_version === $actor->auth_version && $owner->hasVerifiedEmail(), 403);

        return $owner;
    }

    private function reconcile(string $key): ?ProgressPhoto
    {
        try {
            $photo = ProgressPhoto::query()->useWritePdo()->where('storage_key', $key)->first();
            if ($photo !== null) {
                return $photo;
            }
            if (DB::table(ProgressPhotoFiles::TASKS)->useWritePdo()->where('storage_key', $key)->where('kind', 'staging')->exists()) {
                $this->files->purge($key);
                DB::table(ProgressPhotoFiles::TASKS)->where('storage_key', $key)->delete();
            }
        } catch (Throwable) {
            Log::warning('Progress photo storage reconciliation is pending.');
        }

        return null;
    }
}
