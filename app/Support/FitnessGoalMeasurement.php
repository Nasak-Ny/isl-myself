<?php

namespace App\Support;

use App\Models\FitnessGoalTarget;

final class FitnessGoalMeasurement
{
    private const MEASUREMENTS = [
        'body_weight' => ['quantity' => 'weight', 'bounds' => FitnessMeasurementUnits::WEIGHT_BOUNDS],
        'waist_circumference' => ['quantity' => 'circumference', 'bounds' => FitnessMeasurementUnits::WAIST_BOUNDS],
    ];

    public static function unit(string $kind, string $measurementSystem): string
    {
        return FitnessMeasurementUnits::unit(self::MEASUREMENTS[$kind]['quantity'], $measurementSystem);
    }

    public static function entryHint(string $kind, string $measurementSystem): string
    {
        $measurement = self::MEASUREMENTS[$kind];

        return FitnessMeasurementUnits::entryHint($measurement['quantity'], $measurementSystem, $measurement['bounds']);
    }

    public static function forDisplay(string $canonical, string $kind, string $measurementSystem): string
    {
        $measurement = self::MEASUREMENTS[$kind];

        return FitnessMeasurementUnits::forDisplay($canonical, $measurement['quantity'], $measurementSystem, $measurement['bounds']);
    }

    public static function forStorage(string $value, string $kind, string $measurementSystem, string $field): string
    {
        $measurement = self::MEASUREMENTS[$kind];

        return FitnessMeasurementUnits::forStorage($value, $measurement['quantity'], $measurementSystem, $measurement['bounds'], $field);
    }

    public static function describe(FitnessGoalTarget $target, string $kind, string $measurementSystem): string
    {
        $value = self::forDisplay($target->target_value, $kind, $measurementSystem);
        $unit = __(self::unit($kind, $measurementSystem));

        if ($target->target_upper_value === null) {
            return __(':condition :value :unit', [
                'condition' => __(FitnessGoalTarget::COMPARISONS[$target->comparison]),
                'value' => $value,
                'unit' => $unit,
            ]);
        }

        return __('Between :lower and :upper :unit', [
            'lower' => $value,
            'upper' => self::forDisplay($target->target_upper_value, $kind, $measurementSystem),
            'unit' => $unit,
        ]);
    }
}
