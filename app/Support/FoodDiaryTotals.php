<?php

namespace App\Support;

use App\Models\FoodDiaryEntry;
use App\Models\SavedFoodPortion;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;

/**
 * @phpstan-type NutrientTotal array{amount: ?string, incomplete: bool}
 * @phpstan-type Summary array{count: int, estimated: bool, nutrients: array<string, NutrientTotal>}
 *
 * @phpstan-import-type Calculation from FoodNutritionCalculator
 */
final class FoodDiaryTotals
{
    /**
     * @param  Builder<FoodDiaryEntry>  $entries
     * @return array<string, Summary>
     */
    public static function forDay(Builder $entries): array
    {
        $groups = ['day', ...array_keys(FoodDiaryEntry::MEALS)];
        $summary = array_fill_keys($groups, self::emptySummary());

        $rows = (clone $entries)->select(['id', 'meal_type', 'is_estimated', 'incomplete_nutrients', ...array_keys(FoodCatalog::NUTRIENTS)])->lazyById(200);
        foreach ($rows as $entry) {
            foreach (['day', $entry->meal_type] as $group) {
                $summary[$group] = self::addEntry($summary[$group], $entry);
            }
        }

        return $summary;
    }

    /**
     * @param  Builder<FoodDiaryEntry>  $entries  Entries scoped to an owner and a bounded date range.
     * @return array<string, Summary>
     */
    public static function forDates(Builder $entries): array
    {
        $totals = [];
        $rows = (clone $entries)->select(['id', 'diary_date', 'is_estimated', 'incomplete_nutrients', ...array_keys(FoodCatalog::NUTRIENTS)])->lazyById(200);
        foreach ($rows as $entry) {
            $date = $entry->diary_date->toDateString();
            $totals[$date] = self::addEntry($totals[$date] ?? self::emptySummary(), $entry);
        }

        return $totals;
    }

    /** @param  Summary  $summary */
    public static function completeAmount(array $summary, string $field): ?string
    {
        $total = $summary['nutrients'][$field];

        return $summary['count'] === 0 || $total['incomplete'] ? null : $total['amount'];
    }

    /**
     * @return Summary
     */
    public static function emptySummary(): array
    {
        return [
            'count' => 0, 'estimated' => false,
            'nutrients' => array_fill_keys(array_keys(FoodCatalog::NUTRIENTS), ['amount' => null, 'incomplete' => false]),
        ];
    }

    /**
     * @param  iterable<SavedFoodPortion>  $items
     * @return Summary
     */
    public static function forItems(iterable $items): array
    {
        $summary = self::emptySummary();
        foreach ($items as $item) {
            $summary = self::addEntry($summary, $item);
        }

        return $summary;
    }

    /** @return Summary */
    public static function forEntry(FoodDiaryEntry $entry): array
    {
        return self::addEntry(self::emptySummary(), $entry);
    }

    /**
     * @param  Summary  $summary
     * @return Summary
     */
    private static function addEntry(array $summary, FoodDiaryEntry|SavedFoodPortion $entry): array
    {
        $nutrients = [];
        foreach (array_keys(FoodCatalog::NUTRIENTS) as $field) {
            $value = $entry->getAttribute($field);
            $nutrients[$field] = $value === null ? null : (string) $value;
        }

        return self::addNutrients(
            $summary, $nutrients, $entry->is_estimated, $entry instanceof FoodDiaryEntry ? ($entry->incomplete_nutrients ?? []) : [],
        );
    }

    /**
     * @param  iterable<Calculation|null>  $calculations
     * @return Summary
     */
    public static function forCalculations(iterable $calculations): array
    {
        $summary = self::emptySummary();
        foreach ($calculations as $calculation) {
            if ($calculation !== null) {
                $summary = self::addNutrients($summary, $calculation['nutrients'], $calculation['is_estimated']);
            }
        }

        return $summary;
    }

    /**
     * @param  Summary  $summary
     * @param  array<string, string|null>  $nutrients
     * @param  array<string, bool>  $incomplete
     * @return Summary
     */
    private static function addNutrients(array $summary, array $nutrients, bool $estimated, array $incomplete = []): array
    {
        $summary['count']++;
        $summary['estimated'] = $summary['estimated'] || $estimated;
        foreach ($summary['nutrients'] as $field => $total) {
            $value = $nutrients[$field];
            $summary['nutrients'][$field] = $value === null
                ? ['amount' => $total['amount'], 'incomplete' => true]
                : [
                    'amount' => (string) BigDecimal::of($total['amount'] ?? '0')->plus($value),
                    'incomplete' => $total['incomplete'] || ($incomplete[$field] ?? false),
                ];
        }

        return $summary;
    }
}
