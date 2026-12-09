<?php

namespace App\Support;

use App\Models\Recipe;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/** @phpstan-import-type NutrientTotal from FoodDiaryTotals */
final class RecipeNutrition
{
    /**
     * @return array{
     *     batch: array<string, NutrientTotal>, serving: array<string, NutrientTotal>,
     *     batchEstimated: bool, servingEstimated: bool
     * }
     */
    public static function totals(Recipe $recipe): array
    {
        $fields = array_keys(FoodCatalog::NUTRIENTS);
        $amounts = array_fill_keys($fields, null);
        $incomplete = array_fill_keys($fields, false);
        $estimated = false;

        foreach ($recipe->ingredients as $ingredient) {
            $portion = FoodNutritionCalculator::exactFromSnapshot(
                $ingredient->food_snapshot, $ingredient->quantity, $ingredient->quantity_unit, $ingredient->serving_snapshot,
            );
            $estimated = $estimated || $portion['is_estimated'];
            foreach ($portion['nutrients'] as $field => $amount) {
                if ($amount === null) {
                    $incomplete[$field] = true;
                } else {
                    $amounts[$field] = ($amounts[$field] ?? BigRational::of(0))->plus($amount);
                }
            }
        }

        $batch = $serving = [];
        foreach ($amounts as $field => $amount) {
            $batch[$field] = self::displayTotal($amount, $incomplete[$field]);
            $serving[$field] = self::displayTotal($amount?->dividedBy($recipe->serving_yield), $incomplete[$field]);
        }

        return [
            'batch' => $batch, 'serving' => $serving, 'batchEstimated' => $estimated,
            'servingEstimated' => $estimated || $recipe->is_yield_estimated,
        ];
    }

    /** @return NutrientTotal */
    private static function displayTotal(?BigRational $amount, bool $incomplete): array
    {
        return [
            'amount' => $amount === null ? null : (string) $amount->toScale(3, RoundingMode::HalfUp),
            'incomplete' => $incomplete,
        ];
    }
}
