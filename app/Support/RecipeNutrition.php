<?php

namespace App\Support;

use App\Models\Recipe;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * @phpstan-import-type NutrientTotal from FoodDiaryTotals
 * @phpstan-import-type Basis from FoodNutritionCalculator
 *
 * @phpstan-type IngredientSnapshot array{
 *     name: string, name_km: ?string, quantity: string, quantity_unit: string,
 *     basis: Basis, nutrients: array<string, ?string>, is_estimated: bool,
 *     serving: array{name: string, name_km: ?string, equivalent_amount: string, measure_amount: ?string, measure_unit: ?string}|null
 * }
 * @phpstan-type RecipeSnapshot array{
 *     name: string, serving_yield: string, is_yield_estimated: bool, ingredients: list<IngredientSnapshot>
 * }
 * @phpstan-type RecipeCalculation array{quantity: string, nutrients: array<string, NutrientTotal>, is_estimated: bool}
 */
final class RecipeNutrition
{
    /** @return RecipeSnapshot */
    public static function snapshot(Recipe $recipe): array
    {
        $ingredients = [];
        foreach ($recipe->ingredients as $ingredient) {
            $food = $ingredient->food_snapshot;
            $serving = $ingredient->serving_snapshot;
            $ingredients[] = [
                'name' => $food['name'], 'name_km' => $food['name_km'],
                'quantity' => $ingredient->quantity, 'quantity_unit' => $ingredient->quantity_unit,
                'basis' => $food['reference_basis'], 'nutrients' => $food['nutrients'],
                'is_estimated' => $ingredient->is_estimated,
                'serving' => $serving === null ? null : [
                    'name' => $serving['name'], 'name_km' => $serving['name_km'],
                    'equivalent_amount' => $serving['equivalent_amount'],
                    'measure_amount' => $serving['measure_amount'], 'measure_unit' => $serving['measure_unit'],
                ],
            ];
        }

        return [
            'name' => $recipe->name, 'serving_yield' => $recipe->serving_yield,
            'is_yield_estimated' => $recipe->is_yield_estimated, 'ingredients' => $ingredients,
        ];
    }

    /**
     * @return array{
     *     batch: array<string, NutrientTotal>, serving: array<string, NutrientTotal>,
     *     batchEstimated: bool, servingEstimated: bool
     * }
     */
    public static function totals(Recipe $recipe): array
    {
        $snapshot = self::snapshot($recipe);
        [$amounts, $incomplete, $estimated] = self::sumIngredients($snapshot['ingredients']);

        return [
            'batch' => self::displayTotals($amounts, $incomplete, BigRational::of(1)),
            'serving' => self::displayTotals($amounts, $incomplete, BigRational::of(1)->dividedBy($snapshot['serving_yield'])),
            'batchEstimated' => $estimated,
            'servingEstimated' => $estimated || $snapshot['is_yield_estimated'],
        ];
    }

    /**
     * @param  RecipeSnapshot  $snapshot
     * @return RecipeCalculation
     */
    public static function forServings(array $snapshot, string $quantity): array
    {
        $servings = FoodNutritionCalculator::amount($quantity);
        [$amounts, $incomplete, $estimated] = self::sumIngredients($snapshot['ingredients']);
        $nutrients = self::displayTotals($amounts, $incomplete, $servings->dividedBy($snapshot['serving_yield']));
        foreach ($nutrients as $nutrient) {
            if ($nutrient['amount'] !== null && BigDecimal::of($nutrient['amount'])->isGreaterThan('999999999999.999')) {
                throw new InvalidArgumentException('Recipe nutrition exceeds the diary column range.');
            }
        }

        return [
            'quantity' => (string) $servings->toScale(3), 'nutrients' => $nutrients,
            'is_estimated' => $estimated || $snapshot['is_yield_estimated'],
        ];
    }

    /**
     * @param  list<IngredientSnapshot>  $ingredients
     * @return array{array<string, ?BigRational>, array<string, bool>, bool}
     */
    private static function sumIngredients(array $ingredients): array
    {
        $fields = array_keys(FoodCatalog::NUTRIENTS);
        $amounts = array_fill_keys($fields, null);
        $incomplete = array_fill_keys($fields, false);
        $estimated = false;

        foreach ($ingredients as $ingredient) {
            $values = FoodNutritionCalculator::exactAmounts(
                $ingredient['basis'], $ingredient['nutrients'], $ingredient['quantity'], $ingredient['quantity_unit'], $ingredient['serving'],
            );
            $estimated = $estimated || $ingredient['is_estimated'];
            foreach ($values['nutrients'] as $field => $amount) {
                if ($amount === null) {
                    $incomplete[$field] = true;
                } else {
                    $amounts[$field] = ($amounts[$field] ?? BigRational::of(0))->plus($amount);
                }
            }
        }

        return [$amounts, $incomplete, $estimated];
    }

    /**
     * @param  array<string, ?BigRational>  $amounts
     * @param  array<string, bool>  $incomplete
     * @return array<string, NutrientTotal>
     */
    private static function displayTotals(array $amounts, array $incomplete, BigRational $scale): array
    {
        $totals = [];
        foreach ($amounts as $field => $amount) {
            $totals[$field] = [
                'amount' => $amount === null ? null : (string) $amount->multipliedBy($scale)->toScale(3, RoundingMode::HalfUp),
                'incomplete' => $incomplete[$field],
            ];
        }

        return $totals;
    }
}
