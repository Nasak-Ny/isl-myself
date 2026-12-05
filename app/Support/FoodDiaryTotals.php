<?php

namespace App\Support;

use App\Models\FoodDiaryEntry;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;

/**
 * @phpstan-type NutrientTotal array{amount: ?string, incomplete: bool}
 * @phpstan-type Summary array{count: int, estimated: bool, nutrients: array<string, NutrientTotal>}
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
        $fields = array_keys(FoodCatalog::NUTRIENTS);
        $summary = array_fill_keys($groups, self::emptySummary($fields));

        $rows = (clone $entries)->select(['id', 'meal_type', 'is_estimated', ...$fields])->lazyById(200);
        foreach ($rows as $entry) {
            foreach (['day', $entry->meal_type] as $group) {
                $summary[$group] = self::addEntry($summary[$group], $entry);
            }
        }

        return $summary;
    }

    /**
     * @param  list<string>  $fields
     * @return Summary
     */
    private static function emptySummary(array $fields): array
    {
        return [
            'count' => 0, 'estimated' => false,
            'nutrients' => array_fill_keys($fields, ['amount' => null, 'incomplete' => false]),
        ];
    }

    /**
     * @param  Summary  $summary
     * @return Summary
     */
    private static function addEntry(array $summary, FoodDiaryEntry $entry): array
    {
        $summary['count']++;
        $summary['estimated'] = $summary['estimated'] || $entry->is_estimated;
        foreach ($summary['nutrients'] as $field => $total) {
            $value = $entry->getAttribute($field);
            $summary['nutrients'][$field] = $value === null
                ? ['amount' => $total['amount'], 'incomplete' => true]
                : ['amount' => (string) BigDecimal::of($total['amount'] ?? '0')->plus($value), 'incomplete' => $total['incomplete']];
        }

        return $summary;
    }
}
