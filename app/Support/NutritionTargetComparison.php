<?php

namespace App\Support;

use App\Models\NutritionTarget;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * @phpstan-import-type Summary from FoodDiaryTotals
 *
 * @phpstan-type Progress array{percentage: string, bar: string, difference: string, above: bool}
 * @phpstan-type Comparison array{target: string, progress: Progress|null}
 */
final class NutritionTargetComparison
{
    /**
     * @param  Summary  $day
     * @return array<string, Comparison>
     */
    public static function forDay(array $day, ?NutritionTarget $target): array
    {
        return self::forValues($day, self::configuredValues($target));
    }

    /**
     * @param  Summary  $day
     * @param  array<string, string>  $targets  Configured positive targets for the day.
     * @return array<string, Comparison>
     */
    public static function forValues(array $day, array $targets): array
    {
        $comparisons = [];
        foreach ($targets as $nutrient => $value) {
            $amount = FoodDiaryTotals::completeAmount($day, $nutrient);
            $comparisons[$nutrient] = [
                'target' => $value,
                'progress' => $amount === null ? null : self::progress($amount, $value),
            ];
        }

        return $comparisons;
    }

    /** @return array<string, string> */
    public static function configuredValues(?NutritionTarget $target): array
    {
        return array_filter($target?->values() ?? [], fn (?string $value): bool => $value !== null && BigDecimal::of($value)->isPositive());
    }

    /** @return Progress */
    private static function progress(string $amount, string $target): array
    {
        $logged = BigDecimal::of($amount);
        $percentage = $logged->multipliedBy('100')->dividedBy($target, 1, RoundingMode::HalfUp);
        $difference = $logged->minus($target);

        return [
            'percentage' => FoodCatalog::format((string) $percentage),
            'bar' => $percentage->isGreaterThan('100') ? '100' : (string) $percentage,
            'difference' => FoodCatalog::format((string) $difference->abs()),
            'above' => $difference->isPositive(),
        ];
    }
}
