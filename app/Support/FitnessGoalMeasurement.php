<?php

namespace App\Support;

use App\Models\FitnessGoalTarget;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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

    /** @return array{comparison: string, target_value: string, target_upper_value: ?string} */
    public static function validateTarget(string $kind, string $system, mixed $comparison, mixed $targetValue, mixed $targetUpperValue): array
    {
        $precision = $system === 'imperial' ? 3 : 2;
        $numberRules = ['bail', 'required', 'numeric', 'decimal:0,'.$precision];
        $values = Validator::make(compact('comparison', 'targetValue', 'targetUpperValue'), [
            'comparison' => ['required', 'string', Rule::in(array_keys(FitnessGoalTarget::COMPARISONS))],
            'targetValue' => $numberRules,
            'targetUpperValue' => $comparison === 'range' ? $numberRules : ['exclude'],
        ], attributes: [
            'comparison' => __('Target condition'),
            'targetValue' => $comparison === 'range' ? __('Lower target') : __('Target value'),
            'targetUpperValue' => __('Upper target'),
        ])->validate();

        $value = self::forStorage((string) $values['targetValue'], $kind, $system, 'targetValue');
        $upper = $values['comparison'] === 'range'
            ? self::forStorage((string) $values['targetUpperValue'], $kind, $system, 'targetUpperValue')
            : null;

        if ($upper !== null && $upper <= $value) {
            throw ValidationException::withMessages(['targetUpperValue' => __('The upper target must be greater than the lower target at saved precision.')]);
        }

        return ['comparison' => $values['comparison'], 'target_value' => $value, 'target_upper_value' => $upper];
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
