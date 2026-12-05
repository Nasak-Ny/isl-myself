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
        $comparisons = [];
        foreach ($target?->values() ?? [] as $nutrient => $value) {
            if ($value === null || ! BigDecimal::of($value)->isPositive()) {
                continue;
            }

            $total = $day['nutrients'][$nutrient];
            $comparisons[$nutrient] = [
                'target' => $value,
                'progress' => $day['count'] === 0 || $total['incomplete'] || $total['amount'] === null
                    ? null : self::progress($total['amount'], $value),
            ];
        }

        return $comparisons;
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
