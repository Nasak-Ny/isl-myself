<?php

namespace App\Actions;

use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutProgram;
use App\Models\WorkoutProgramDay;
use App\Support\WorkoutPrescription;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ManageWorkoutProgram
{
    /** @param array<string, mixed> $draft */
    public function create(User $user, array $draft, string $token): WorkoutProgram
    {
        Gate::forUser($user)->authorize('create', WorkoutProgram::class);
        $details = $this->validateDetails($draft);

        return DB::transaction(function () use ($user, $details, $token): WorkoutProgram {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $existing = $owner->workoutPrograms()->where('creation_token', $token)->first();
            if ($existing !== null) {
                return $existing;
            }

            return $owner->workoutPrograms()->forceCreate([...$details, 'creation_token' => $token]);
        }, attempts: 3);
    }

    /** @param array<string, mixed> $draft */
    public function edit(User $user, int $id, int $revision, array $draft): int
    {
        return $this->change($user, $id, $revision, fn (WorkoutProgram $program): bool => $program->update($this->validateDetails($draft)));
    }

    public function archive(User $user, int $id, int $revision): int
    {
        return $this->change($user, $id, $revision, fn (WorkoutProgram $program): bool => $program->forceFill(['archived_at' => now()])->save());
    }

    public function restore(User $user, int $id, int $revision): int
    {
        return $this->change($user, $id, $revision, fn (WorkoutProgram $program): bool => $program->archived_at !== null
            && $program->forceFill(['archived_at' => null])->save(), 'restore');
    }

    public function duplicate(User $user, int $id, int $revision, string $token): WorkoutProgram
    {
        Gate::forUser($user)->authorize('create', WorkoutProgram::class);

        return DB::transaction(function () use ($user, $id, $revision, $token): WorkoutProgram {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $source = $this->lockedProgram($owner, $id, $revision, 'duplicate');
            $existing = $owner->workoutPrograms()->where('creation_token', $token)->first();
            if ($existing !== null) {
                return $existing;
            }

            $source->load(['days.exercises.exercise' => fn ($query) => $query->referenceableBy($owner)]);
            $copy = $owner->workoutPrograms()->forceCreate([
                'name' => mb_substr(__('Copy of :program', ['program' => $source->name]), 0, 120),
                'description' => $source->description, 'creation_token' => $token,
            ]);

            foreach ($source->days as $day) {
                $dayCopy = $day->replicate()->unsetRelations();
                $copy->days()->save($dayCopy);
                foreach ($day->exercises as $entry) {
                    $entryCopy = $entry->replicate()->unsetRelations();
                    $entryCopy->forceFill(['exercise_id' => $entry->exercise?->id]);
                    $dayCopy->exercises()->save($entryCopy);
                }
            }

            return $copy;
        }, attempts: 3);
    }

    /** @param array<string, mixed> $draft */
    public function saveDay(User $user, int $id, int $revision, ?int $dayId, array $draft): int
    {
        return $this->change($user, $id, $revision, function (WorkoutProgram $program) use ($dayId, $draft): void {
            $details = Validator::make(['dayDraft' => $draft], [
                'dayDraft' => ['required', 'array:name,weekday,notes'],
                'dayDraft.name' => ['required', 'string', 'max:120'],
                'dayDraft.weekday' => ['nullable', 'integer', 'between:1,7'],
                'dayDraft.notes' => ['nullable', 'string', 'max:2000'],
            ], [], [
                'dayDraft' => __('Workout day'), 'dayDraft.name' => __('Day name'),
                'dayDraft.weekday' => __('Weekday'), 'dayDraft.notes' => __('Notes'),
            ])->validate()['dayDraft'];
            $details = [
                'name' => trim($details['name']),
                'weekday' => filled($details['weekday'] ?? null) ? (int) $details['weekday'] : null,
                'notes' => filled($details['notes'] ?? null) ? trim($details['notes']) : null,
            ];

            if ($dayId !== null) {
                $program->days()->findOrFail($dayId)->update($details);

                return;
            }

            $position = $program->days()->count() + 1;
            if ($position > WorkoutProgram::MAX_DAYS) {
                throw ValidationException::withMessages(['program' => __('A program can contain up to 14 workout days.')]);
            }
            $program->days()->forceCreate([...$details, 'position' => $position]);
        });
    }

    public function removeDay(User $user, int $id, int $revision, int $dayId): int
    {
        return $this->change($user, $id, $revision, function (WorkoutProgram $program) use ($dayId): void {
            $day = $program->days()->findOrFail($dayId);
            $this->removePosition($program->days(), $day, $day->position);
        });
    }

    public function moveDay(User $user, int $id, int $revision, int $dayId, int|string $destination): int
    {
        return $this->change($user, $id, $revision, function (WorkoutProgram $program) use ($dayId, $destination): bool {
            $day = $program->days()->findOrFail($dayId);

            return $this->movePosition($program->days(), $day, $destination);
        });
    }

    /**
     * @param  array{tracking_mode: string, load_convention: ?string, equipment_type: string}|null  $expectedCatalog
     * @param  array<string, mixed>  $draft
     */
    public function saveExercise(
        User $user,
        int $id,
        int $revision,
        int $dayId,
        ?int $entryId,
        ?int $exerciseId,
        ?array $expectedCatalog,
        string $system,
        array $draft,
    ): int {
        return $this->change($user, $id, $revision, function (WorkoutProgram $program) use ($user, $dayId, $entryId, $exerciseId, $expectedCatalog, $system, $draft): void {
            $day = $program->days()->findOrFail($dayId);
            $entry = $entryId === null ? null : $day->exercises()->findOrFail($entryId);
            abort_if($entry === null && $exerciseId === null, 404);

            $catalog = $exerciseId === null ? null : Exercise::query()->readableBy($user)->whereNull('archived_at')
                ->lockForUpdate()->findOrFail($exerciseId);
            if ($catalog !== null) {
                Gate::forUser($user)->authorize('view', $catalog);
                if ($catalog->recordingConfiguration() !== $expectedCatalog) {
                    throw ValidationException::withMessages(['program' => __('This exercise changed in the catalog. Choose it again before saving.')]);
                }
            }

            $recording = $catalog?->recordingConfiguration() ?? $entry->recordingConfiguration();
            if ($recording['tracking_mode'] === 'weight_reps' && filled($draft['planned_load'] ?? null)) {
                $current = $user->preferences()->lockForUpdate()->first()->measurement_system ?? 'metric';
                WorkoutPrescription::ensureSystem($system, $current);
            }
            $attributes = WorkoutPrescription::validate(
                $draft, $recording['tracking_mode'], $system,
                $catalog === null ? $entry->planned_load_kg : null,
                $entry !== null && $catalog !== null,
            );

            if ($entry !== null) {
                $entry->forceFill([
                    ...$attributes, ...$recording, 'exercise_id' => $catalog->id ?? $entry->exercise_id,
                ])->save();

                return;
            }

            $position = $day->exercises()->count() + 1;
            if ($position > WorkoutProgramDay::MAX_EXERCISES) {
                throw ValidationException::withMessages(['program' => __('A workout day can contain up to 30 exercises.')]);
            }
            $day->exercises()->forceCreate([
                ...$attributes, ...$recording, 'exercise_id' => $catalog->id, 'position' => $position,
            ]);
        });
    }

    public function removeExercise(User $user, int $id, int $revision, int $dayId, int $entryId): int
    {
        return $this->change($user, $id, $revision, function (WorkoutProgram $program) use ($dayId, $entryId): void {
            $day = $program->days()->findOrFail($dayId);
            $entry = $day->exercises()->findOrFail($entryId);
            $this->removePosition($day->exercises(), $entry, $entry->position);
        });
    }

    public function moveExercise(User $user, int $id, int $revision, int $dayId, int $entryId, int|string $destination): int
    {
        return $this->change($user, $id, $revision, function (WorkoutProgram $program) use ($dayId, $entryId, $destination): bool {
            $day = $program->days()->findOrFail($dayId);
            $entry = $day->exercises()->findOrFail($entryId);

            return $this->movePosition($day->exercises(), $entry, $destination);
        });
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array{name: string, description: ?string}
     */
    private function validateDetails(array $draft): array
    {
        $validated = Validator::make(['programDraft' => $draft], [
            'programDraft' => ['required', 'array:name,description'],
            'programDraft.name' => ['required', 'string', 'max:120'],
            'programDraft.description' => ['nullable', 'string', 'max:2000'],
        ], [], [
            'programDraft' => __('Workout program'), 'programDraft.name' => __('Program name'),
            'programDraft.description' => __('Description'),
        ])->validate()['programDraft'];

        return [
            'name' => trim($validated['name']),
            'description' => filled($validated['description'] ?? null) ? trim($validated['description']) : null,
        ];
    }

    /** @param Closure(WorkoutProgram): (bool|void) $write */
    private function change(User $user, int $id, int $revision, Closure $write, string $ability = 'update'): int
    {
        return DB::transaction(function () use ($user, $id, $revision, $write, $ability): int {
            $program = $this->lockedProgram($user, $id, $revision, $ability);
            if ($write($program) !== false) {
                $program->increment('revision');
            }

            return $program->revision;
        }, attempts: 3);
    }

    private function lockedProgram(User $user, int $id, int $revision, string $ability): WorkoutProgram
    {
        $program = $user->workoutPrograms()->lockForUpdate()->findOrFail($id);
        Gate::forUser($user)->authorize('view', $program);
        if ($program->revision !== $revision) {
            throw ValidationException::withMessages(['program' => __('This program changed elsewhere. Reload the program before saving.')]);
        }
        Gate::forUser($user)->authorize($ability, $program);

        return $program;
    }

    /**
     * @template TChild of Model
     * @template TParent of Model
     *
     * @param  HasMany<TChild, TParent>  $siblings
     * @param  TChild  $record
     */
    private function movePosition(HasMany $siblings, Model $record, int|string $destination): bool
    {
        $position = $record->getAttribute('position');
        $count = $siblings->count();

        if (is_string($destination)) {
            abort_unless(in_array($destination, ['up', 'down'], true), 404);
            $target = $position + ($destination === 'up' ? -1 : 1);
            if ($target < 1 || $target > $count) {
                return false;
            }
        } else {
            if ($destination < 0 || $destination >= $count) {
                throw ValidationException::withMessages(['program' => __('Choose a position within this list.')]);
            }
            $target = $destination + 1;
        }

        if ($position === $target) {
            return false;
        }

        $step = $target > $position ? -1 : 1;
        $between = $siblings->whereBetween('position', [min($position, $target), max($position, $target)])
            ->where('position', '!=', $position)
            ->reorder('position', $step === -1 ? 'asc' : 'desc')
            ->get();

        // Vacate the source slot, then shift each sibling into the slot just freed.
        $record::withoutTimestamps(function () use ($record, $between, $step, $target): void {
            $record->forceFill(['position' => 0])->save();
            foreach ($between as $sibling) {
                $sibling->forceFill(['position' => $sibling->getAttribute('position') + $step])->save();
            }
            $record->forceFill(['position' => $target])->save();
        });

        return true;
    }

    /**
     * @template TChild of Model
     * @template TParent of Model
     *
     * @param  HasMany<TChild, TParent>  $siblings
     * @param  TChild  $record
     */
    private function removePosition(HasMany $siblings, Model $record, int $position): void
    {
        $record->delete();
        foreach ($siblings->where('position', '>', $position)->get() as $following) {
            $following->decrement('position');
        }
    }
}
