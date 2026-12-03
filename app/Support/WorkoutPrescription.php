<?php

namespace App\Support;

use App\Models\WorkoutProgramExercise;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class WorkoutPrescription
{
    public const LOAD_BOUNDS = ['0', '1000'];

    public const EMPTY = [
        'planned_sets' => null, 'planned_reps_min' => null, 'planned_reps_max' => null,
        'planned_duration_seconds' => null, 'planned_load' => null, 'rest_seconds' => null,
        'notes' => null, 'confirm_review' => false,
    ];

    /** @return array<string, string|int|bool|null> */
    public static function draft(WorkoutProgramExercise $entry, string $system): array
    {
        return [
            ...self::EMPTY,
            ...$entry->only(['planned_sets', 'planned_reps_min', 'planned_reps_max', 'planned_duration_seconds', 'rest_seconds', 'notes']),
            'planned_load' => $entry->planned_load_kg === null
                ? null : FitnessMeasurementUnits::forDisplay($entry->planned_load_kg, 'weight', $system, self::LOAD_BOUNDS),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{planned_sets: int, planned_reps_min: ?int, planned_reps_max: ?int, planned_duration_seconds: ?int, planned_load_kg: ?string, rest_seconds: ?int, notes: ?string}
     */
    public static function validate(array $input, string $mode, string $system, ?string $originalLoad, bool $review): array
    {
        $reps = $mode !== 'duration';
        $precision = $system === 'imperial' ? 3 : 2;
        $validated = Validator::make(['prescription' => $input], [
            'prescription' => ['required', 'array:'.implode(',', array_keys(self::EMPTY))],
            'prescription.planned_sets' => ['required', 'integer', 'between:1,20'],
            'prescription.planned_reps_min' => $reps ? ['required', 'integer', 'between:1,1000'] : ['prohibited'],
            'prescription.planned_reps_max' => $reps ? ['required', 'integer', 'between:1,1000', 'gte:prescription.planned_reps_min'] : ['prohibited'],
            'prescription.planned_duration_seconds' => $reps ? ['prohibited'] : ['required', 'integer', 'between:1,3600'],
            'prescription.planned_load' => $mode === 'weight_reps' ? ['nullable', 'numeric', 'decimal:0,'.$precision] : ['prohibited'],
            'prescription.rest_seconds' => ['nullable', 'integer', 'between:0,3600'],
            'prescription.notes' => ['nullable', 'string', 'max:2000'],
            'prescription.confirm_review' => $review ? ['accepted'] : ['sometimes', 'boolean'],
        ], [], [
            'prescription' => __('Training prescription'),
            'prescription.planned_sets' => __('Planned sets'),
            'prescription.planned_reps_min' => __('Minimum repetitions'),
            'prescription.planned_reps_max' => __('Maximum repetitions'),
            'prescription.planned_duration_seconds' => __('Duration per set (seconds)'),
            'prescription.planned_load' => __('Planned load'),
            'prescription.rest_seconds' => __('Rest (seconds)'),
            'prescription.notes' => __('Notes'),
            'prescription.confirm_review' => __('Recording configuration review'),
        ])->validate()['prescription'];

        $load = $validated['planned_load'] ?? null;
        $canonical = null;
        if ($mode === 'weight_reps' && filled($load)) {
            $canonical = self::canonicalLoad((string) $load, $system, $originalLoad, 'prescription.planned_load');
        }

        return [
            'planned_sets' => (int) $validated['planned_sets'],
            'planned_reps_min' => $reps ? (int) $validated['planned_reps_min'] : null,
            'planned_reps_max' => $reps ? (int) $validated['planned_reps_max'] : null,
            'planned_duration_seconds' => $reps ? null : (int) $validated['planned_duration_seconds'],
            'planned_load_kg' => $canonical,
            'rest_seconds' => filled($validated['rest_seconds'] ?? null) ? (int) $validated['rest_seconds'] : null,
            'notes' => filled($validated['notes'] ?? null) ? trim($validated['notes']) : null,
        ];
    }

    public static function canonicalLoad(string $load, string $system, ?string $originalLoad, string $field): string
    {
        if ($originalLoad !== null && BigDecimal::of($load)->isEqualTo(FitnessMeasurementUnits::forDisplay($originalLoad, 'weight', $system, self::LOAD_BOUNDS))) {
            return $originalLoad;
        }

        return FitnessMeasurementUnits::forStorage($load, 'weight', $system, self::LOAD_BOUNDS, $field);
    }

    public static function ensureSystem(string $mounted, string $current): void
    {
        if ($mounted !== $current) {
            throw ValidationException::withMessages([
                'prescription.planned_load' => __('Your measurement units changed. Reopen the prescription before saving the load.'),
            ]);
        }
    }
}
