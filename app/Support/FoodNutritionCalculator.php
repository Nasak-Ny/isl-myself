<?php

namespace App\Support;

use App\Models\Food;
use App\Models\FoodServing;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * @phpstan-type Basis array{reference_amount: string, reference_unit: string, reference_label: ?string}
 * @phpstan-type Portion array{
 *     id: int, name: string, name_km: ?string, equivalent_amount: string,
 *     measure_amount: ?string, measure_unit: ?string, source_reference: ?string, is_estimated: bool, reference_basis: Basis
 * }
 * @phpstan-type Calculation array{
 *     quantity: string, quantity_unit: string, equivalent_amount: string, reference_basis: Basis,
 *     serving: ?Portion, nutrients: array<string, ?string>,
 *     food_source: array{type: string, reference: ?string, is_estimated: bool}, is_estimated: bool
 * }
 */
final class FoodNutritionCalculator
{
    public const MIN_EQUIVALENT = '0.000001';

    /** @return Calculation */
    public static function calculate(Food $food, string $quantity, string $unit, ?FoodServing $serving = null): array
    {
        $count = self::amount($quantity);
        $basis = $food->referenceBasis();
        $basisAmount = self::amount($basis['reference_amount']);
        $basisUnit = $basis['reference_unit'];
        if (! isset(FoodCatalog::UNITS[$basisUnit])) {
            throw new InvalidArgumentException('Unsupported nutrition reference unit.');
        }

        $equivalent = self::equivalent($food, $count, $unit, $serving);
        if ($equivalent->isLessThan(self::MIN_EQUIVALENT) || $equivalent->isGreaterThan(FoodCatalog::MAX_REFERENCE)) {
            throw new InvalidArgumentException('Equivalent amount is outside the supported range.');
        }

        $factor = $equivalent->dividedBy($basisAmount);
        $nutrients = [];
        foreach (array_keys(FoodCatalog::NUTRIENTS) as $field) {
            $value = $food->getAttribute($field);
            $nutrients[$field] = $value === null ? null : (string) $factor->multipliedBy($value)->toScale(3, RoundingMode::HalfUp);
        }

        return [
            'quantity' => (string) $count->toScale(3),
            'quantity_unit' => $unit,
            'equivalent_amount' => (string) $equivalent->toScale(6, RoundingMode::HalfUp),
            'reference_basis' => $basis,
            'serving' => $serving === null ? null : [
                'id' => $serving->id, 'name' => $serving->name, 'name_km' => $serving->name_km,
                'equivalent_amount' => $serving->equivalent_amount, 'measure_amount' => $serving->measure_amount,
                'measure_unit' => $serving->measure_unit, 'source_reference' => $serving->source_reference,
                'is_estimated' => $serving->is_estimated, 'reference_basis' => $serving->referenceBasis(),
            ],
            'nutrients' => $nutrients,
            'food_source' => ['type' => $food->source_type, 'reference' => $food->source_reference, 'is_estimated' => $food->is_estimated],
            'is_estimated' => $food->is_estimated || $serving?->is_estimated === true,
        ];
    }

    private static function equivalent(Food $food, BigRational $count, string $unit, ?FoodServing $serving): BigRational
    {
        if ($serving === null) {
            if ($unit !== $food->reference_unit) {
                throw new InvalidArgumentException('A food-specific equivalent is required for this unit.');
            }

            return $count;
        }

        if ($serving->archived_at !== null || ! $serving->isCompatibleWith($food)
            || ($serving->user_id !== null && ! $food->isShared() && $serving->user_id !== $food->user_id)
            || ($serving->user_id === null && ! $food->isShared())) {
            throw new InvalidArgumentException('The serving is incompatible with this food.');
        }

        $portion = self::amount($serving->equivalent_amount);
        if ($unit === 'portion') {
            return $count->multipliedBy($portion);
        }
        if ($unit !== $serving->measure_unit || $serving->measure_amount === null
            || ! in_array($unit, FoodServing::measureUnits($food->reference_unit), true)) {
            throw new InvalidArgumentException('A food-specific equivalent is required for this unit.');
        }

        return $count->multipliedBy($portion)->dividedBy(self::amount($serving->measure_amount));
    }

    private static function amount(string $value): BigRational
    {
        $value = trim($value);
        if (! preg_match(FoodCatalog::DECIMAL_PATTERN, $value)) {
            throw new InvalidArgumentException('Expected a decimal quantity with up to three decimal places.');
        }
        $decimal = BigRational::of($value);
        if ($decimal->isLessThan('0.001') || $decimal->isGreaterThan(FoodCatalog::MAX_REFERENCE)) {
            throw new InvalidArgumentException('Quantity is outside the supported range.');
        }

        return $decimal;
    }
}
