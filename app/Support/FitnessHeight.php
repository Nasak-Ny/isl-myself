<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class FitnessHeight
{
    public const MIN_CM = 50;

    public const MAX_CM = 300;

    private const INCHES_PER_FOOT = 12;

    public static function fromImperial(int $feet, string $inches): BigDecimal
    {
        return BigDecimal::of($inches)->plus($feet * self::INCHES_PER_FOOT)->multipliedBy(FitnessMeasurementUnits::CENTIMETERS_PER_INCH);
    }

    /** @return array{feet: string, inches: string} */
    public static function toImperial(string $centimeters): array
    {
        $height = BigDecimal::of($centimeters);
        $rounding = match (true) {
            $height->isEqualTo(self::MIN_CM) => RoundingMode::Ceiling,
            $height->isEqualTo(self::MAX_CM) => RoundingMode::Floor,
            default => RoundingMode::HalfUp,
        };
        $totalInches = $height->dividedBy(FitnessMeasurementUnits::CENTIMETERS_PER_INCH, 3, $rounding);
        $feet = intdiv($totalInches->toScale(0, RoundingMode::Down)->toInt(), self::INCHES_PER_FOOT);
        $inches = $totalInches->minus($feet * self::INCHES_PER_FOOT)->strippedOfTrailingZeros();

        return ['feet' => (string) $feet, 'inches' => (string) $inches];
    }
}
