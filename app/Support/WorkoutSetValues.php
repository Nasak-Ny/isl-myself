<?php

namespace App\Support;

use App\Models\WorkoutSessionExercise;
use App\Models\WorkoutSet;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

final class WorkoutSetValues
{
    public const MAX_REPS = 1000;

    public const MAX_DURATION_SECONDS = 3600;

    public static function displayResult(WorkoutSet $set, string $system): string
    {
        if ($set->duration_seconds !== null) {
            return __(':seconds s', ['seconds' => $set->duration_seconds]);
        }

        $reps = __(':count reps', ['count' => $set->reps]);
        if ($set->load_kg === null) {
            return $reps;
        }

        return FitnessMeasurementUnits::forDisplay($set->load_kg, 'weight', $system, WorkoutPrescription::LOAD_BOUNDS)
            .' '.__(FitnessMeasurementUnits::unit('weight', $system)).' × '.$reps;
    }

    /** @return array{load: ?string, reps: ?int, duration: ?int} */
    public static function draft(WorkoutSet $set, WorkoutSessionExercise $exercise, string $system): array
    {
        $load = $set->status === 'pending' ? $exercise->planned_load_kg : $set->load_kg;

        return [
            'load' => $load === null ? null : FitnessMeasurementUnits::forDisplay($load, 'weight', $system, WorkoutPrescription::LOAD_BOUNDS),
            'reps' => $set->reps, 'duration' => $set->duration_seconds,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{load_kg: ?string, reps: ?int, duration_seconds: ?int}
     */
    public static function validate(array $input, WorkoutSet $set, WorkoutSessionExercise $exercise, string $system, ?string $field = null): array
    {
        $mode = $exercise->tracking_mode;
        $field ??= 'setDrafts.'.$set->id;
        $data = [];
        Arr::set($data, $field, $input);
        $weighted = $mode === 'weight_reps';
        $timed = $mode === 'duration';
        $precision = $system === 'imperial' ? 3 : 2;
        $validated = Validator::make($data, [
            $field => ['required', 'array:load,reps,duration'],
            $field.'.load' => $weighted ? ['required', 'numeric', 'decimal:0,'.$precision] : ['prohibited'],
            $field.'.reps' => $timed ? ['prohibited'] : ['required', 'integer', 'between:1,'.self::MAX_REPS],
            $field.'.duration' => $timed ? ['required', 'integer', 'between:1,'.self::MAX_DURATION_SECONDS] : ['prohibited'],
        ], [], [
            $field.'.load' => __('Weight'),
            $field.'.reps' => __('Reps'),
            $field.'.duration' => __('Duration (seconds)'),
        ])->validate();
        $values = Arr::get($validated, $field);

        return [
            'load_kg' => $weighted ? WorkoutPrescription::canonicalLoad(
                (string) $values['load'], $system, $set->status === 'completed' ? $set->load_kg : $exercise->planned_load_kg, $field.'.load',
            ) : null,
            'reps' => $timed ? null : (int) $values['reps'],
            'duration_seconds' => $timed ? (int) $values['duration'] : null,
        ];
    }
}
