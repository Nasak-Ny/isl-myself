<?php

namespace App\Actions;

use App\Models\Exercise;
use App\Models\Food;
use App\Models\FoodServing;
use App\Models\User;
use App\Support\AdminAuditAction;
use App\Support\SharedCatalog;
use App\Support\SharedFoodIllustration;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use RuntimeException;
use Throwable;

final class ManageSharedCatalog
{
    public function __construct(private WriteAdminAuditLog $audit) {}

    /** @param array<string, mixed> $draft */
    public function saveExercise(int $actorId, ?int $id, ?string $snapshot, string $key, array $draft): Exercise
    {
        return DB::transaction(function () use ($actorId, $id, $snapshot, $key, $draft): Exercise {
            $this->authorizeActor($actorId);
            $catalog = SharedCatalog::Exercise;
            $query = Exercise::query()->whereNull('user_id')->lockForUpdate();
            if ($id === null && ($existing = (clone $query)->where('catalog_key', $key)->first()) !== null) {
                return $existing;
            }
            $exercise = $id === null ? new Exercise : $query->findOrFail($id);
            $this->ensureCurrent($catalog, $exercise, $snapshot);

            [$details, $roles] = ManageExercise::validateDraft($draft, shared: true);
            $recording = $exercise->recordingConfiguration();
            if ($id !== null && array_replace($recording, array_intersect_key($details, $recording)) !== $recording) {
                throw ValidationException::withMessages(['draft.equipment_type' => __('Create a replacement exercise to change its recording configuration.')]);
            }
            $exercise->forceFill($details);
            $currentRoles = $exercise->muscles->pluck('role', 'muscle_key')->all();
            if ($id !== null && ! $exercise->isDirty() && $currentRoles == $roles) {
                return $exercise;
            }
            if ($id === null) {
                $exercise->forceFill(['catalog_key' => $key]);
            }
            $this->persist($exercise);
            if ($currentRoles != $roles) {
                $exercise->syncMuscles($roles);
            }
            $this->record($actorId, $catalog, $exercise->id, $id === null ? 'created' : 'updated');

            return $exercise;
        }, attempts: 3);
    }

    /** @param array<string, mixed> $draft */
    public function saveFood(int $actorId, ?int $id, ?string $snapshot, string $key, array $draft): Food
    {
        return DB::transaction(function () use ($actorId, $id, $snapshot, $key, $draft): Food {
            $this->authorizeActor($actorId);
            $catalog = SharedCatalog::Food;
            $query = SharedCatalog::foods()->lockForUpdate();
            if ($id === null && ($existing = (clone $query)->where('catalog_key', $key)->first()) !== null) {
                return $existing;
            }
            $food = $id === null ? new Food : $query->findOrFail($id);
            $this->ensureCurrent($catalog, $food, $snapshot);

            $details = ManageFood::validateDraft($draft);
            if ($id === null) {
                $food->fill($details)->forceFill(['catalog_key' => $key, 'source_snapshot' => $food->sourceSnapshot()]);
            } else {
                $previous = $food->sourceSnapshot();
                $referenceLabel = $food->reference_label;
                $basis = $food->referenceBasis();
                $food->fill($details);
                if ($food->referenceBasis() !== $basis || $food->reference_label !== $referenceLabel) {
                    throw ValidationException::withMessages(['catalog' => __('Create a replacement food to change its reference basis.')]);
                }
                if ($food->nutritionReference() !== $previous['nutrition']) {
                    if ($food->source_reference === $previous['reference']) {
                        $food->source_reference = null;
                    }
                    $food->source_type = $food->source_type === 'estimate' ? 'estimate' : 'manual';
                }
                if (! $food->isDirty()) {
                    return $food;
                }
                $food->forceFill(['source_snapshot' => $previous]);
            }

            $this->persist($food);
            $this->record($actorId, $catalog, $food->id, $id === null ? 'created' : 'updated');

            return $food;
        }, attempts: 3);
    }

    /**
     * @param  array{reference_amount: string, reference_unit: string, reference_label: ?string}  $basis
     * @param  array<string, mixed>  $draft
     */
    public function saveServing(int $actorId, int $foodId, ?int $id, ?string $snapshot, string $key, array $basis, array $draft): FoodServing
    {
        return DB::transaction(function () use ($actorId, $foodId, $id, $snapshot, $key, $basis, $draft): FoodServing {
            $this->authorizeActor($actorId);
            $food = SharedCatalog::foods()->lockForUpdate()->findOrFail($foodId);
            $query = $food->servings()->whereNull('user_id')->lockForUpdate();
            if ($id === null && ($existing = (clone $query)->where('catalog_key', $key)->first()) !== null) {
                return $existing;
            }
            $serving = $id === null ? $food->servings()->make() : $query->findOrFail($id);
            $this->ensureCurrent(SharedCatalog::Serving, $serving, $snapshot);
            $this->ensureActiveFood($food);
            if ($basis !== $food->referenceBasis()) {
                throw ValidationException::withMessages(['catalog' => __('The food reference changed. Reopen the serving form before saving.')]);
            }
            $details = ManageFoodServing::validateDraft($draft, $food->reference_unit);
            if ($id !== null && ! $serving->isCompatibleWith($food) && ! ($details['reviewed'] ?? false)) {
                throw ValidationException::withMessages(['draft.reviewed' => __('Confirm the equivalent amount for the current food reference.')]);
            }
            unset($details['reviewed']);

            $nameKey = FoodServing::nameKey($details['name']);
            if ($serving->archived_at === null) {
                $this->ensureUnique($food, $nameKey, $id, 'draft.name');
            }
            $serving->fill($details)->forceFill(['name_key' => $nameKey, ...$basis]);
            if ($id !== null && ! $serving->isDirty()) {
                return $serving;
            }
            if ($id === null) {
                $serving->forceFill(['catalog_key' => $key]);
            }

            $this->persist($serving);
            $this->record($actorId, SharedCatalog::Serving, $serving->id, $id === null ? 'created' : 'updated');

            return $serving;
        }, attempts: 3);
    }

    public function changeStatus(int $actorId, SharedCatalog $catalog, int $id, string $snapshot, bool $archive, ?int $foodId = null): bool
    {
        return DB::transaction(function () use ($actorId, $catalog, $id, $snapshot, $archive, $foodId): bool {
            $this->authorizeActor($actorId);
            $food = $catalog === SharedCatalog::Serving
                ? SharedCatalog::foods()->lockForUpdate()->findOrFail($foodId ?? 0) : null;
            $record = $food === null
                ? $catalog->query()->lockForUpdate()->findOrFail($id)
                : $food->servings()->whereNull('user_id')->lockForUpdate()->findOrFail($id);
            $this->ensureCurrent($catalog, $record, $snapshot);
            if (($record->archived_at !== null) === $archive) {
                return false;
            }

            if (! $archive && $record instanceof FoodServing && $food !== null) {
                $this->ensureActiveFood($food);
                if (! $record->isCompatibleWith($food)) {
                    throw ValidationException::withMessages(['catalog' => __('Review and correct the serving reference before restoring it.')]);
                }
                $this->ensureUnique($food, $record->name_key, $record->id, 'catalog');
            }

            $record->forceFill(['archived_at' => $archive ? now() : null]);
            $this->persist($record);
            $this->record($actorId, $catalog, $record->id, $archive ? 'archived' : 'restored');

            return true;
        }, attempts: 3);
    }

    public function replaceIllustration(int $actorId, int $id, string $snapshot, ?UploadedFile $upload): bool
    {
        $path = 'foods/'.Str::uuid().'.png';
        $disk = Storage::disk('public');
        $staged = false;
        try {
            return DB::transaction(function () use ($actorId, $id, $snapshot, $upload, $path, $disk, &$staged): bool {
                $this->authorizeActor($actorId);
                $food = SharedCatalog::foods()->lockForUpdate()->findOrFail($id);
                $this->ensureCurrent(SharedCatalog::Food, $food, $snapshot);
                $png = SharedFoodIllustration::prepare($upload);
                try {
                    $previous = $food->illustrationPath();
                    if ($previous !== null && $disk->fileExists($previous)
                        && $disk->size($previous) === strlen($png) && $disk->get($previous) === $png) {
                        return false;
                    }
                    $staged = true;
                    $stored = $disk->put($path, $png);
                } catch (FilesystemException $failure) {
                    report($failure);
                    $stored = false;
                }
                if (! $stored) {
                    throw ValidationException::withMessages(['illustration' => __('The illustration could not be saved.')]);
                }
                $food->forceFill(['image_path' => $path]);
                $this->persist($food);
                $this->audit->webCatalogChange($actorId, AdminAuditAction::SharedFoodIllustrationChanged, SharedCatalog::Food, $food->id);

                return true;
            });
        } catch (Throwable $failure) {
            if ($staged) {
                try {
                    if (! SharedCatalog::foods()->whereKey($id)->where('image_path', $path)->exists()) {
                        $disk->delete($path);
                    }
                } catch (Throwable $cleanupFailure) {
                    report($cleanupFailure);
                }
            }
            throw $failure;
        }
    }

    private function authorizeActor(int $actorId): void
    {
        $actor = User::query()->lockForUpdate()->find($actorId, ['id', 'email_verified_at', 'suspended_at']);
        abort_if($actor === null, 403);
        Gate::forUser($actor)->authorize('manage-shared-catalogs');
    }

    private function ensureCurrent(SharedCatalog $catalog, Exercise|Food|FoodServing $record, ?string $snapshot): void
    {
        if ($record->exists && $catalog->snapshot($record, locked: true) !== $snapshot) {
            throw ValidationException::withMessages(['catalog' => __('This catalog record changed. Reopen it and review the current values.')]);
        }
    }

    private function ensureActiveFood(Food $food): void
    {
        if ($food->archived_at !== null) {
            throw ValidationException::withMessages(['catalog' => __('Restore the parent food before changing this serving.')]);
        }
    }

    private function ensureUnique(Food $food, string $nameKey, ?int $id, string $field): void
    {
        $matches = $food->servings()->whereNull('user_id')->whereNull('archived_at')->where('name_key', $nameKey);
        if ($id !== null) {
            $matches->whereKeyNot($id);
        }
        if ($matches->lockForUpdate()->first(['id']) !== null) {
            throw ValidationException::withMessages([$field => __('This food already has an active shared serving with this name.')]);
        }
    }

    private function persist(Exercise|Food|FoodServing $record): void
    {
        if (! $record->save()) {
            throw new RuntimeException('The shared catalog record could not be saved.');
        }
    }

    private function record(int $actorId, SharedCatalog $catalog, int $id, string $operation): void
    {
        $this->audit->webCatalogChange($actorId, $catalog->audit($operation), $catalog, $id);
    }
}
