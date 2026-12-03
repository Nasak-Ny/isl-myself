<?php

namespace App\Actions;

use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Models\WorkoutSessionExercise;
use App\Models\WorkoutSet;
use App\Support\WorkoutOrder;
use App\Support\WorkoutSetValues;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ManageWorkoutSession
{
    public function addExercise(User $user, int $id, int $revision, int $exerciseId): int
    {
        return $this->change($user, $id, $revision, function (WorkoutSession $session) use ($exerciseId, $user): void {
            $position = $session->exercises()->count() + 1;
            if ($position > WorkoutSession::MAX_EXERCISES) {
                throw ValidationException::withMessages(['workout' => __('A workout can contain up to 30 exercises.')]);
            }
            $exercise = Exercise::query()->readableBy($user)->whereNull('archived_at')->lockForUpdate()->findOrFail($exerciseId);
            Gate::forUser($user)->authorize('view', $exercise);
            if ($session->exercises()->where('exercise_id', $exercise->id)->exists()) {
                throw ValidationException::withMessages(['workout' => __('This exercise is already in this workout. Add a set to the existing entry.')]);
            }
            $entry = $session->exercises()->forceCreate([
                ...$exercise->recordingConfiguration(), 'exercise_id' => $exercise->id, 'exercise_name' => $exercise->name,
                'exercise_name_km' => $exercise->name_km, 'position' => $position,
            ]);
            $entry->sets()->forceCreate(['position' => 1]);
        });
    }

    public function removeExercise(User $user, int $id, int $revision, int $exerciseId, bool $confirmed = false): int
    {
        return $this->change($user, $id, $revision, function (WorkoutSession $session) use ($exerciseId, $confirmed): void {
            $exercise = $session->exercises()->findOrFail($exerciseId);
            if (! $confirmed && $exercise->sets()->where('status', 'completed')->exists()) {
                throw ValidationException::withMessages(['workout' => __('Confirm removal of this exercise and its recorded sets.')]);
            }
            WorkoutOrder::remove($session->exercises(), $exercise, $exercise->position);
        });
    }

    public function moveExercise(User $user, int $id, int $revision, int $exerciseId, int|string $destination): int
    {
        return $this->change($user, $id, $revision, function (WorkoutSession $session) use ($exerciseId, $destination): bool {
            $exercise = $session->exercises()->findOrFail($exerciseId);

            return WorkoutOrder::move($session->exercises(), $exercise, $destination, 'workout');
        });
    }

    public function addSet(User $user, int $id, int $revision, int $exerciseId): int
    {
        return $this->change($user, $id, $revision, function (WorkoutSession $session) use ($exerciseId): void {
            $exercise = $session->exercises()->findOrFail($exerciseId);
            $position = $exercise->sets()->count() + 1;
            if ($position > WorkoutSessionExercise::MAX_SETS) {
                throw ValidationException::withMessages(['workout' => __('An exercise can contain up to 30 sets.')]);
            }
            $exercise->sets()->forceCreate(['position' => $position]);
        });
    }

    /** @param array<string, mixed> $draft */
    public function saveSet(User $user, int $id, int $revision, int $setId, string $system, array $draft, bool $correction = false): int
    {
        return $this->change($user, $id, $revision, function (WorkoutSession $session) use ($user, $setId, $system, $draft, $correction): bool {
            $set = $session->sets()->with('workoutSessionExercise')->findOrFail($setId);
            $exercise = $set->workoutSessionExercise;
            $this->ensureSetUnits($user, $exercise, $system);
            $values = WorkoutSetValues::validate($draft, $set, $exercise, $system);
            $set->forceFill($values);
            if ($set->status === 'completed' && ! $set->isDirty()) {
                return false;
            }
            if ($set->status !== ($correction ? 'completed' : 'pending')) {
                throw ValidationException::withMessages(['workout' => __('This set is no longer ready for that action.')]);
            }

            $finished = now();
            $set->forceFill(['status' => 'completed', 'completed_at' => $set->completed_at ?? $finished])->save();
            if (! $correction && $set->set_type === 'working' && $exercise->rest_seconds > 0) {
                $session->forceFill(['rest_ends_at' => $finished->addSeconds($exercise->rest_seconds)])->save();
            }

            return true;
        });
    }

    public function updateSet(User $user, int $id, int $revision, int $setId, string $operation): int
    {
        return $this->change($user, $id, $revision, function (WorkoutSession $session) use ($setId, $operation): bool {
            $set = $session->sets()->findOrFail($setId);
            $attributes = match ($operation) {
                'skip' => $set->status === 'pending' ? ['status' => 'skipped'] : [],
                'reopen' => $set->status !== 'pending'
                    ? ['status' => 'pending', 'load_kg' => null, 'reps' => null, 'duration_seconds' => null, 'completed_at' => null] : [],
                'warmup', 'working' => ['set_type' => $operation],
                default => abort(404),
            };

            $set->forceFill($attributes);

            return $set->isDirty() && $set->save();
        });
    }

    public function removeSet(User $user, int $id, int $revision, int $setId, bool $confirmed): int
    {
        return $this->change($user, $id, $revision, function (WorkoutSession $session) use ($setId, $confirmed): void {
            $set = $session->sets()->with('workoutSessionExercise')->findOrFail($setId);
            if ($set->status === 'completed' && ! $confirmed) {
                throw ValidationException::withMessages(['workout' => __('Confirm removal of the recorded set.')]);
            }
            WorkoutOrder::remove($set->workoutSessionExercise->sets(), $set, $set->position);
        });
    }

    /** @param array<string, mixed> $draft */
    public function saveDetails(User $user, int $id, int $revision, string $target, ?int $recordId, array $draft): int
    {
        return $this->change($user, $id, $revision, function (WorkoutSession $session) use ($target, $recordId, $draft): bool {
            $record = match ($target) {
                'session' => $session,
                'exercise' => $session->exercises()->findOrFail($recordId),
                'set' => $session->sets()->findOrFail($recordId),
                default => abort(404),
            };
            $canEditRest = $record instanceof WorkoutSessionExercise && $record->planned_sets === null;
            $valid = Validator::make(['details' => $draft], [
                'details' => ['array:name,notes,rest_seconds'],
                'details.name' => $target === 'session' ? ['required', 'string', 'max:120'] : ['prohibited'],
                'details.notes' => ['nullable', 'string', 'max:2000'],
                'details.rest_seconds' => $canEditRest ? ['nullable', 'integer', 'between:0,3600'] : ['prohibited'],
            ], [], ['details.name' => __('Workout name'), 'details.notes' => __('Notes'), 'details.rest_seconds' => __('Rest (seconds)')])->validate()['details'];

            $record->fill(['notes' => filled($valid['notes'] ?? null) ? trim($valid['notes']) : null]);
            if ($target === 'session') {
                $record->fill(['name' => trim($valid['name'])]);
            }
            if ($canEditRest) {
                $record->fill(['rest_seconds' => $valid['rest_seconds'] ?? null]);
            }

            return $record->isDirty() && $record->save();
        });
    }

    public function adjustRest(User $user, int $id, int $revision, int $delta): int
    {
        abort_unless(in_array($delta, [-15, 0, 15], true), 404);

        return $this->change($user, $id, $revision, function (WorkoutSession $session) use ($delta): bool {
            $clock = now();
            $remaining = ($session->rest_ends_at?->getTimestamp() ?? 0) - $clock->getTimestamp();
            $seconds = $delta === 0 || $remaining <= 0 ? 0 : min(3600, max(0, $remaining + $delta));
            $session->forceFill(['rest_ends_at' => $seconds === 0 ? null : $clock->addSeconds($seconds)]);

            return $session->isDirty() && $session->save();
        });
    }

    public function finish(User $user, int $id, int $revision, bool $skipPending, ?string $notes = null): int
    {
        return $this->end($user, $id, $revision, 'completed', $skipPending, $notes);
    }

    public function cancel(User $user, int $id, int $revision): int
    {
        return $this->end($user, $id, $revision, 'cancelled', false, null);
    }

    /** @param array<string, mixed> $draft */
    public function correct(User $user, int $id, int $revision, string $target, ?int $recordId, string $system, array $draft): int
    {
        return $this->change($user, $id, $revision, function (WorkoutSession $session) use ($user, $target, $recordId, $system, $draft): bool {
            $record = match ($target) {
                'session' => $session,
                'exercise' => $session->exercises()->findOrFail($recordId),
                'set' => $session->sets()->with('workoutSessionExercise')->findOrFail($recordId),
                default => abort(404),
            };
            $actuals = $record instanceof WorkoutSet && $record->status === 'completed';
            $dateRules = ['prohibited'];
            if ($record instanceof WorkoutSession) {
                $timezone = $user->preferences()->first()->timezone ?? config('app.timezone');
                $dateRules = ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:'.now($timezone)->toDateString()];
            }
            $valid = Validator::make(['details' => $draft], [
                'details' => ['required', 'array:name,workout_date,notes,set_type,load,reps,duration'],
                'details.name' => $target === 'session' ? ['required', 'string', 'max:120'] : ['prohibited'],
                'details.workout_date' => $dateRules,
                'details.notes' => ['nullable', 'string', 'max:2000'],
                'details.set_type' => $target === 'set' ? ['required', 'in:working,warmup'] : ['prohibited'],
                'details.load' => $actuals ? [] : ['prohibited'],
                'details.reps' => $actuals ? [] : ['prohibited'],
                'details.duration' => $actuals ? [] : ['prohibited'],
            ], [], [
                'details.name' => __('Workout name'), 'details.workout_date' => __('Workout date'),
                'details.notes' => __('Notes'), 'details.set_type' => __('Set type'),
            ])->validate()['details'];

            $record->notes = filled($valid['notes'] ?? null) ? trim($valid['notes']) : null;
            if ($record instanceof WorkoutSession) {
                $record->forceFill(['name' => trim($valid['name']), 'workout_date' => $valid['workout_date']]);
            }
            if ($record instanceof WorkoutSet) {
                $record->set_type = $valid['set_type'];
                if ($actuals) {
                    $exercise = $record->workoutSessionExercise;
                    $this->ensureSetUnits($user, $exercise, $system);
                    $values = WorkoutSetValues::validate(array_intersect_key($draft, array_flip(['load', 'reps', 'duration'])), $record, $exercise, $system, 'details');
                    $record->forceFill($values);
                }
            }

            return $record->isDirty() && $record->save();
        }, ability: 'correct');
    }

    public function delete(User $user, int $id, int $revision): void
    {
        DB::transaction(function () use ($user, $id, $revision): void {
            $session = $this->lock($user, $id);
            $this->authorizeChange($user, $session, $revision, 'delete');
            $session->delete();
        }, attempts: 3);
    }

    private function ensureSetUnits(User $user, WorkoutSessionExercise $exercise, string $system): void
    {
        if ($exercise->tracking_mode === 'weight_reps' && $system !== ($user->preferences()->lockForUpdate()->first()->measurement_system ?? 'metric')) {
            throw ValidationException::withMessages(['workout' => __('Your measurement units changed. Reload the workout before saving a weight.')]);
        }
    }

    private function end(User $user, int $id, int $revision, string $status, bool $skipPending, ?string $notes): int
    {
        return DB::transaction(function () use ($user, $id, $revision, $status, $skipPending, $notes): int {
            $session = $this->lock($user, $id);
            if ($session->status === $status) {
                return $session->revision;
            }
            $this->authorizeChange($user, $session, $revision);
            if ($notes !== null) {
                Validator::make(['finishNotes' => $notes], ['finishNotes' => ['nullable', 'string', 'max:2000']], [], ['finishNotes' => __('Notes')])->validate();
                $session->notes = filled($notes) ? trim($notes) : null;
            }
            if ($status === 'completed') {
                if (! $session->sets()->where('status', 'completed')->exists()) {
                    throw ValidationException::withMessages(['workout' => __('Complete at least one set before finishing.')]);
                }
                if (! $skipPending && $session->sets()->where('status', 'pending')->exists()) {
                    throw ValidationException::withMessages(['workout' => __('Confirm that unfinished sets should be skipped.')]);
                }
                WorkoutSet::query()->whereIn('workout_session_exercise_id', $session->exercises()->reorder()->select('id'))
                    ->where('status', 'pending')->update(['status' => 'skipped']);
            }
            $session->forceFill(['status' => $status, $status.'_at' => now(), 'rest_ends_at' => null])->save();
            $session->increment('revision');

            return $session->revision;
        }, attempts: 3);
    }

    /** @param Closure(WorkoutSession): (bool|void) $write */
    private function change(User $user, int $id, int $revision, Closure $write, string $ability = 'update'): int
    {
        return DB::transaction(function () use ($user, $id, $revision, $write, $ability): int {
            $session = $this->lock($user, $id);
            $this->authorizeChange($user, $session, $revision, $ability);
            if ($write($session) !== false) {
                $session->increment('revision');
            }

            return $session->revision;
        }, attempts: 3);
    }

    private function lock(User $user, int $id): WorkoutSession
    {
        $owner = User::query()->lockForUpdate()->findOrFail($user->id);
        $session = $owner->workoutSessions()->lockForUpdate()->findOrFail($id);
        Gate::forUser($owner)->authorize('view', $session);

        return $session;
    }

    private function authorizeChange(User $user, WorkoutSession $session, int $revision, string $ability = 'update'): void
    {
        Gate::forUser($user)->authorize($ability, $session);
        if ($session->revision !== $revision) {
            throw ValidationException::withMessages(['workout' => __('This workout changed elsewhere. Reload the workout before saving.')]);
        }
    }
}
