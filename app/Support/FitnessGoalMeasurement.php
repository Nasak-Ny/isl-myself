<?php

namespace App\Support;

use App\Models\FitnessGoalTarget;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

final class FitnessGoalMeasurement
{
    private const MEASUREMENTS = [
        'body_weight' => ['metric' => 'kg', 'imperial' => 'lb', 'factor' => '0.45359237', 'min' => '20', 'max' => '500'],
        'waist_circumference' => ['metric' => 'cm', 'imperial' => 'in', 'factor' => '2.54', 'min' => '30', 'max' => '300'],
    ];

    public static function unit(string $kind, string $measurementSystem): string
    {
        return self::MEASUREMENTS[$kind][$measurementSystem === 'imperial' ? 'imperial' : 'metric'];
    }

    public static function entryHint(string $kind, string $measurementSystem): string
    {
        $measurement = self::MEASUREMENTS[$kind];

        return __('Enter a value from :min to :max :unit.', [
            'min' => self::forDisplay($measurement['min'], $kind, $measurementSystem),
            'max' => self::forDisplay($measurement['max'], $kind, $measurementSystem),
            'unit' => __(self::unit($kind, $measurementSystem)),
        ]);
    }

    public static function forDisplay(string $canonical, string $kind, string $measurementSystem): string
    {
        $value = BigDecimal::of($canonical);

        if ($measurementSystem === 'imperial') {
            $measurement = self::MEASUREMENTS[$kind];
            $rounding = match (true) {
                $value->isEqualTo($measurement['min']) => RoundingMode::Ceiling,
                $value->isEqualTo($measurement['max']) => RoundingMode::Floor,
                default => RoundingMode::HalfUp,
            };
            $value = $value->dividedBy($measurement['factor'], 3, $rounding);
        }

        return (string) $value->strippedOfTrailingZeros();
    }

    public static function forStorage(string $value, string $kind, string $measurementSystem, string $field): string
    {
        $measurement = self::MEASUREMENTS[$kind];
        $canonical = BigDecimal::of($value);

        if ($measurementSystem === 'imperial') {
            $canonical = $canonical->multipliedBy($measurement['factor']);
        }

        if ($canonical->isLessThan($measurement['min']) || $canonical->isGreaterThan($measurement['max'])) {
            throw ValidationException::withMessages([$field => self::entryHint($kind, $measurementSystem)]);
        }

        return (string) $canonical->toScale(2, RoundingMode::HalfUp);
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
