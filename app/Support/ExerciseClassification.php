<?php

namespace App\Support;

final class ExerciseClassification
{
    public const MUSCLES = [
        'chest' => 'Chest',
        'shoulders' => 'Shoulders',
        'triceps' => 'Triceps',
        'biceps' => 'Biceps',
        'forearms' => 'Forearms',
        'lats' => 'Lats',
        'upper_back' => 'Upper back',
        'traps' => 'Traps',
        'lower_back' => 'Lower back',
        'abdominals' => 'Abdominals',
        'obliques' => 'Obliques',
        'glutes' => 'Glutes',
        'quadriceps' => 'Quadriceps',
        'hamstrings' => 'Hamstrings',
        'calves' => 'Calves',
        'adductors' => 'Adductors',
        'abductors' => 'Abductors',
    ];

    public const EQUIPMENT = [
        'barbell' => 'Barbell',
        'dumbbell' => 'Dumbbell',
        'kettlebell' => 'Kettlebell',
        'cable' => 'Cable',
        'smith_machine' => 'Smith machine',
        'plate_loaded_machine' => 'Plate-loaded machine',
        'selectorized_machine' => 'Selectorized machine',
        'resistance_band' => 'Resistance band',
        'bodyweight' => 'Bodyweight',
        'other' => 'Other equipment',
    ];

    public const TRACKING = [
        'weight_reps' => 'Weight and reps',
        'reps' => 'Reps',
        'duration' => 'Duration',
    ];

    public const LOADS = [
        'total_weight' => ['label' => 'Total weight', 'description' => 'Record the total external load, including the bar when its weight is known.'],
        'per_side' => ['label' => 'Per side', 'description' => 'Record the load on one side.'],
        'per_dumbbell' => ['label' => 'Per dumbbell', 'description' => 'Record the load of one dumbbell.'],
        'machine_indicated' => ['label' => 'Machine-indicated resistance', 'description' => 'Record the resistance shown by the equipment.'],
        'bodyweight' => ['label' => 'Bodyweight', 'description' => 'Count repetitions without an external load or assistance.'],
        'added_weight' => ['label' => 'Added weight', 'description' => 'Record the external load added to the bodyweight movement.'],
        'assisted_weight' => ['label' => 'Assisted weight', 'description' => 'Record the amount of assistance supplied by the equipment.'],
    ];

    /** @return array{tracking_mode: string, load_convention: ?string} */
    public static function suggested(string $equipment): array
    {
        return match ($equipment) {
            'bodyweight' => ['tracking_mode' => 'reps', 'load_convention' => 'bodyweight'],
            'resistance_band', 'other' => ['tracking_mode' => 'reps', 'load_convention' => null],
            'dumbbell' => ['tracking_mode' => 'weight_reps', 'load_convention' => 'per_dumbbell'],
            'plate_loaded_machine' => ['tracking_mode' => 'weight_reps', 'load_convention' => 'per_side'],
            'selectorized_machine', 'cable', 'smith_machine' => ['tracking_mode' => 'weight_reps', 'load_convention' => 'machine_indicated'],
            default => ['tracking_mode' => 'weight_reps', 'load_convention' => 'total_weight'],
        };
    }

    /** @return list<string> */
    public static function allowedLoads(string $mode): array
    {
        return match ($mode) {
            'weight_reps' => ['total_weight', 'per_side', 'per_dumbbell', 'machine_indicated', 'added_weight', 'assisted_weight'],
            'reps' => ['bodyweight'],
            default => [],
        };
    }

    public static function acceptsLoad(string $mode, ?string $load): bool
    {
        return $load === null
            ? in_array($mode, ['reps', 'duration'], true)
            : in_array($load, self::allowedLoads($mode), true);
    }
}
