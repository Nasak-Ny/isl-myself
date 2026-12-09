<?php

namespace App\Support;

use App\Models\SavedFoodPortion;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * @phpstan-import-type SelectedSource from FoodCatalog
 * @phpstan-import-type Calculation from FoodNutritionCalculator
 */
final class SavedFoodPortionValues
{
    /**
     * @param  SelectedSource|null  $selection
     * @return array<string, mixed>|null
     */
    public static function prepare(User $owner, ?SavedFoodPortion $item, ?array $selection, mixed $quantity, mixed $unit): ?array
    {
        abort_if($item === null && $selection === null, 404);

        $validated = Validator::make(['draft' => ['quantity' => is_string($quantity) ? trim($quantity) : $quantity], 'quantityUnit' => $unit], [
            'draft.quantity' => FoodCatalog::quantityRules(),
            'quantityUnit' => ['required', 'string', Rule::in(['portion', ...array_keys(FoodCatalog::UNITS)])],
        ], ['draft.quantity.regex' => __('Enter a decimal number with up to three decimal places.')], [
            'draft.quantity' => __('Quantity'), 'quantityUnit' => __('Quantity unit'),
        ])->validate();
        $quantity = $validated['draft']['quantity'];
        $unit = $validated['quantityUnit'];

        if ($selection === null && $item->quantity_unit === $unit
            && BigDecimal::of($quantity)->isEqualTo($item->quantity)) {
            return null;
        }

        try {
            [$calculation, $sources] = self::calculate($owner, $item, $selection, $quantity, $unit);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([
                'draft.quantity' => __('Enter a positive quantity up to 10,000 within the supported equivalent range.'),
            ]);
        }

        return [
            ...$sources, 'quantity' => $calculation['quantity'], 'quantity_unit' => $calculation['quantity_unit'],
            'equivalent_amount' => $calculation['equivalent_amount'], ...$calculation['nutrients'],
            'is_estimated' => $calculation['is_estimated'],
        ];
    }

    /**
     * @param  SelectedSource|null  $selection
     * @return array{Calculation, array<string, mixed>}
     */
    private static function calculate(User $owner, ?SavedFoodPortion $item, ?array $selection, string $quantity, string $unit): array
    {
        if ($selection === null) {
            abort_if($item === null, 404);
            if ($unit !== $item->quantity_unit) {
                throw new InvalidArgumentException('Choose a current serving before changing its unit.');
            }

            return [FoodNutritionCalculator::calculateFromSnapshot($item->food_snapshot, $quantity, $unit, $item->serving_snapshot), []];
        }

        [$food, $serving] = FoodCatalog::lockReviewedSelection($owner, $selection);
        $calculation = FoodNutritionCalculator::calculate($food, $quantity, $unit, $serving);

        return [$calculation, [
            'food_id' => $food->id, 'food_serving_id' => $serving?->id,
            'food_snapshot' => FoodNutritionCalculator::foodSnapshot($food), 'serving_snapshot' => $calculation['serving'],
        ]];
    }
}
