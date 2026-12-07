<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class FitnessMeasurementUnits
{
    public const WEIGHT_BOUNDS = ['20', '500'];

    public const WAIST_BOUNDS = ['30', '300'];

    public const CENTIMETERS_PER_INCH = '2.54';

    private const KILOGRAMS_PER_POUND = '0.45359237';

    public static function unit(string $quantity, string $system): string
    {
        return match ($quantity) {
            'weight' => $system === 'imperial' ? 'lb' : 'kg',
            'circumference' => $system === 'imperial' ? 'in' : 'cm',
            'percentage' => '%',
            default => throw new InvalidArgumentException('Unsupported measurement quantity.'),
        };
    }

    /** @param array{string, string} $bounds */
    public static function forDisplay(string $canonical, string $quantity, string $system, array $bounds): string
    {
        $value = BigDecimal::of($canonical);
        $factor = self::factor($quantity, $system);

        if ($factor !== null) {
            [$minimum, $maximum] = $bounds;
            $rounding = match (true) {
                $value->isEqualTo($minimum) => RoundingMode::Ceiling,
                $value->isEqualTo($maximum) => RoundingMode::Floor,
                default => RoundingMode::HalfUp,
            };
            $value = $value->dividedBy($factor, 3, $rounding);
        }

        return (string) $value->strippedOfTrailingZeros();
    }

    public static function displayCalculated(BigDecimal|BigRational $canonical, string $quantity, string $system): string
    {
        $factor = self::factor($quantity, $system);
        $value = $factor === null
            ? $canonical->toScale(2, RoundingMode::HalfUp)
            : $canonical->toBigRational()->dividedBy($factor)->toScale(3, RoundingMode::HalfUp);

        return (string) $value->strippedOfTrailingZeros();
    }

    /** @param array{string, string} $bounds */
    public static function forStorage(string $value, string $quantity, string $system, array $bounds, string $errorField): string
    {
        $canonical = self::toCanonical($value, $quantity, $system);

        if ($canonical->isLessThan($bounds[0]) || $canonical->isGreaterThan($bounds[1])) {
            throw ValidationException::withMessages([$errorField => self::entryHint($quantity, $system, $bounds)]);
        }

        return (string) $canonical->toScale(2, RoundingMode::HalfUp);
    }

    public static function toCanonical(string $value, string $quantity, string $system): BigDecimal
    {
        return BigDecimal::of($value)->multipliedBy(self::factor($quantity, $system) ?? '1');
    }

    /** @param array{string, string} $bounds */
    public static function entryHint(string $quantity, string $system, array $bounds): string
    {
        return __('Enter a value from :min to :max :unit.', [
            'min' => self::forDisplay($bounds[0], $quantity, $system, $bounds),
            'max' => self::forDisplay($bounds[1], $quantity, $system, $bounds),
            'unit' => __(self::unit($quantity, $system)),
        ]);
    }

    private static function factor(string $quantity, string $system): ?string
    {
        if ($system !== 'imperial') {
            return null;
        }

        return match ($quantity) {
            'weight' => self::KILOGRAMS_PER_POUND,
            'circumference' => self::CENTIMETERS_PER_INCH,
            'percentage' => null,
            default => throw new InvalidArgumentException('Unsupported measurement quantity.'),
        };
    }
}
