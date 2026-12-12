<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

final class CardioMetrics
{
    public const MAX_DISTANCE_METRES = 1_000_000;

    public static function distanceUnit(string $system): string
    {
        return $system === 'imperial' ? 'mi' : 'km';
    }

    private static function metresPerUnit(string $system): string
    {
        return $system === 'imperial' ? '1609.344' : '1000';
    }

    public static function displayDistance(int $metres, string $system): string
    {
        return (string) BigDecimal::of($metres)->dividedBy(self::metresPerUnit($system), 3, RoundingMode::HalfUp)
            ->strippedOfTrailingZeros();
    }

    public static function storeDistance(string $input, string $system, ?int $savedMetres): int
    {
        $distance = BigDecimal::of($input);
        if ($savedMetres !== null && $distance->isEqualTo(self::displayDistance($savedMetres, $system))) {
            return $savedMetres;
        }

        $metres = $distance->multipliedBy(self::metresPerUnit($system))->toScale(0, RoundingMode::HalfUp);
        if ($metres->isLessThan(1) || $metres->isGreaterThan(self::MAX_DISTANCE_METRES)) {
            throw ValidationException::withMessages(['draft.distance' => __('Enter a distance from :min to :max :unit.', [
                'min' => '0.001', 'max' => self::displayDistance(self::MAX_DISTANCE_METRES, $system),
                'unit' => __(self::distanceUnit($system)),
            ])]);
        }

        return $metres->toInt();
    }

    public static function paceSeconds(int $duration, int $metres, string $system): int
    {
        return BigRational::of($duration)->multipliedBy(self::metresPerUnit($system))->dividedBy($metres)
            ->toScale(0, RoundingMode::HalfUp)->toInt();
    }

    public static function speed(int $duration, int $metres, string $system): string
    {
        return (string) BigRational::of($metres)->multipliedBy(3600)->dividedBy(self::metresPerUnit($system))->dividedBy($duration)
            ->toScale(1, RoundingMode::HalfUp);
    }
}
