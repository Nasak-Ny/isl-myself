<?php

namespace App\Actions;

use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutProgram;
use App\Models\WorkoutSession;
use App\Models\WorkoutSet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class StartWorkoutSession
{
    public function __invoke(User $user, string $token, ?int $programId = null, ?int $dayId = null, ?int $revision = null): WorkoutSession
    {
        Gate::forUser($user)->authorize('viewAny', WorkoutSession::class);

        return DB::transaction(function () use ($user, $token, $programId, $dayId, $revision): WorkoutSession {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $existing = $owner->workoutSessions()->where('creation_token', $token)->first()
                ?? $owner->workoutSessions()->where('active_slot', 1)->first();
            if ($existing !== null) {
                return $existing;
            }

            $timezone = $owner->preferences()->first()->timezone ?? config('app.timezone');
            $started = now();
            $attributes = [
                'name' => __('Untitled workout'), 'status' => 'active', 'creation_token' => $token,
                'started_at' => $started, 'workout_date' => $started->setTimezone($timezone)->toDateString(), 'timezone' => $timezone,
            ];

            if ($programId === null) {
                return $owner->workoutSessions()->forceCreate($attributes);
            }

            $program = $owner->workoutPrograms()->lockForUpdate()->findOrFail($programId);
            Gate::forUser($owner)->authorize('update', $program);
            if ($program->revision !== $revision) {
                throw ValidationException::withMessages(['startWorkout' => __('This program changed elsewhere. Reload the program before starting a workout.')]);
            }

            return $this->copyDay($owner, $program, $dayId, $attributes);
        }, attempts: 3);
    }

    /** @param array<string, mixed> $attributes */
    private function copyDay(User $owner, WorkoutProgram $program, ?int $dayId, array $attributes): WorkoutSession
    {
        $day = $program->days()->findOrFail($dayId);
        $prescriptions = $day->exercises()->get();
        if ($prescriptions->isEmpty()) {
            throw ValidationException::withMessages(['startWorkout' => __('Add at least one exercise to this day before starting.')]);
        }
        if ($prescriptions->pluck('exercise_id')->filter()->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['startWorkout' => __('This program day repeats an exercise. Review the day in Workout Programs before starting.')]);
        }

        $catalog = Exercise::query()->readableBy($owner)->whereNull('archived_at')
            ->whereIn('id', $prescriptions->pluck('exercise_id')->filter()->unique())
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        foreach ($prescriptions as $entry) {
            $exercise = $catalog->get($entry->exercise_id);
            if ($exercise === null || $exercise->recordingConfiguration() !== $entry->recordingConfiguration()) {
                throw ValidationException::withMessages([
                    'startWorkout' => __('Review unavailable exercises and recording changes in this day before starting.'),
                ]);
            }
        }

        $session = $owner->workoutSessions()->forceCreate([
            ...$attributes, 'name' => $day->name, 'program_name' => $program->name, 'day_name' => $day->name,
            'workout_program_id' => $program->id, 'workout_program_day_id' => $day->id,
        ]);
        $sets = [];
        foreach ($prescriptions as $index => $entry) {
            $exercise = $catalog->get($entry->exercise_id);
            assert($exercise instanceof Exercise);
            $copy = $session->exercises()->forceCreate([
                ...$entry->only(['exercise_id', 'planned_sets', 'planned_reps_min', 'planned_reps_max', 'planned_duration_seconds', 'planned_load_kg', 'rest_seconds']),
                ...$entry->recordingConfiguration(),
                'workout_program_exercise_id' => $entry->id, 'exercise_name' => $exercise->name, 'exercise_name_km' => $exercise->name_km,
                'position' => $index + 1, 'prescription_notes' => $entry->notes,
            ]);

            foreach (range(1, $entry->planned_sets) as $position) {
                $sets[] = [
                    'workout_session_exercise_id' => $copy->id, 'position' => $position,
                    'created_at' => $session->started_at, 'updated_at' => $session->started_at,
                ];
            }
        }
        WorkoutSet::query()->insert($sets);

        return $session;
    }
}
