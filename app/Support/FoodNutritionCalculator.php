<?php

namespace App\Support;

use App\Models\Food;
use App\Models\FoodServing;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * @phpstan-type Basis array{reference_amount: string, reference_unit: string, reference_label: ?string}
 * @phpstan-type Conversion array{equivalent_amount: string, measure_amount: ?string, measure_unit: ?string}
 * @phpstan-type Portion array{
 *     id: int, name: string, name_km: ?string, equivalent_amount: string,
 *     measure_amount: ?string, measure_unit: ?string, source_reference: ?string, is_estimated: bool, reference_basis: Basis
 * }
 * @phpstan-type FoodSnapshot array{
 *     id: int, name: string, name_km: ?string, brand: ?string, category: string,
 *     reference_basis: Basis, nutrients: array<string, ?string>,
 *     source: array{type: string, reference: ?string, is_estimated: bool},
 *     original_source: array{type: string, reference: ?string, nutrition: array<string, ?string>}|null
 * }
 * @phpstan-type Calculation array{
 *     quantity: string, quantity_unit: string, equivalent_amount: string, reference_basis: Basis,
 *     serving: ?Portion, nutrients: array<string, ?string>,
 *     food_source: array{type: string, reference: ?string, is_estimated: bool}, is_estimated: bool
 * }
 * @phpstan-type ExactCalculation array{
 *     quantity: string, quantity_unit: string, equivalent_amount: BigRational, reference_basis: Basis,
 *     serving: ?Portion, nutrients: array<string, ?BigRational>,
 *     food_source: array{type: string, reference: ?string, is_estimated: bool}, is_estimated: bool
 * }
 */
final class FoodNutritionCalculator
{
    public const MIN_EQUIVALENT = '0.000001';

    /** @return Calculation */
    public static function calculate(Food $food, string $quantity, string $unit, ?FoodServing $serving = null): array
    {
        if ($serving !== null && ($serving->archived_at !== null || ! $serving->isCompatibleWith($food)
            || ($serving->user_id !== null && ! $food->isShared() && $serving->user_id !== $food->user_id)
            || ($serving->user_id === null && ! $food->isShared()))) {
            throw new InvalidArgumentException('The serving is incompatible with this food.');
        }

        return self::calculateFromSnapshot(
            self::foodSnapshot($food), $quantity, $unit, $serving === null ? null : self::servingSnapshot($serving),
        );
    }

    /** @return FoodSnapshot */
    public static function foodSnapshot(Food $food): array
    {
        return [
            'id' => $food->id, 'name' => $food->name, 'name_km' => $food->name_km, 'brand' => $food->brand, 'category' => $food->category,
            'reference_basis' => $food->referenceBasis(),
            'nutrients' => array_intersect_key($food->nutritionReference(), FoodCatalog::NUTRIENTS),
            'source' => ['type' => $food->source_type, 'reference' => $food->source_reference, 'is_estimated' => $food->is_estimated],
            'original_source' => $food->source_snapshot,
        ];
    }

    /** @return Portion */
    public static function servingSnapshot(FoodServing $serving): array
    {
        return [
            'id' => $serving->id, 'name' => $serving->name, 'name_km' => $serving->name_km,
            'equivalent_amount' => $serving->equivalent_amount, 'measure_amount' => $serving->measure_amount,
            'measure_unit' => $serving->measure_unit, 'source_reference' => $serving->source_reference,
            'is_estimated' => $serving->is_estimated, 'reference_basis' => $serving->referenceBasis(),
        ];
    }

    /**
     * @param  FoodSnapshot  $food
     * @param  Portion|null  $serving
     * @return Calculation
     */
    public static function calculateFromSnapshot(array $food, string $quantity, string $unit, ?array $serving = null): array
    {
        $exact = self::exactFromSnapshot($food, $quantity, $unit, $serving);

        return [
            ...$exact,
            'equivalent_amount' => (string) $exact['equivalent_amount']->toScale(6, RoundingMode::HalfUp),
            'nutrients' => array_map(
                static fn (?BigRational $amount): ?string => $amount === null ? null : (string) $amount->toScale(3, RoundingMode::HalfUp),
                $exact['nutrients'],
            ),
        ];
    }

    /**
     * @param  FoodSnapshot  $food
     * @param  Portion|null  $serving
     * @return ExactCalculation
     */
    public static function exactFromSnapshot(array $food, string $quantity, string $unit, ?array $serving = null): array
    {
        $basis = $food['reference_basis'];
        $amounts = self::exactAmounts($basis, $food['nutrients'], $quantity, $unit, $serving);

        return [
            ...$amounts,
            'quantity_unit' => $unit,
            'reference_basis' => $basis,
            'serving' => $serving,
            'food_source' => $food['source'],
            'is_estimated' => $food['source']['is_estimated'] || ($serving['is_estimated'] ?? false),
        ];
    }

    /**
     * @param  Basis  $basis
     * @param  array<string, ?string>  $referenceNutrients
     * @param  Conversion|null  $serving
     * @return array{quantity: string, equivalent_amount: BigRational, nutrients: array<string, ?BigRational>}
     */
    public static function exactAmounts(array $basis, array $referenceNutrients, string $quantity, string $unit, ?array $serving): array
    {
        $count = self::amount($quantity);
        $basisAmount = self::amount($basis['reference_amount']);
        $basisUnit = $basis['reference_unit'];
        if (! isset(FoodCatalog::UNITS[$basisUnit])) {
            throw new InvalidArgumentException('Unsupported nutrition reference unit.');
        }

        $equivalent = self::equivalent($basisUnit, $count, $unit, $serving);
        if ($equivalent->isLessThan(self::MIN_EQUIVALENT) || $equivalent->isGreaterThan(FoodCatalog::MAX_REFERENCE)) {
            throw new InvalidArgumentException('Equivalent amount is outside the supported range.');
        }

        $factor = $equivalent->dividedBy($basisAmount);
        $nutrients = [];
        foreach (array_keys(FoodCatalog::NUTRIENTS) as $field) {
            $value = $referenceNutrients[$field];
            $nutrients[$field] = $value === null ? null : $factor->multipliedBy($value);
        }

        return [
            'quantity' => (string) $count->toScale(3),
            'equivalent_amount' => $equivalent,
            'nutrients' => $nutrients,
        ];
    }

    /** @param Conversion|null $serving */
    private static function equivalent(string $basisUnit, BigRational $count, string $unit, ?array $serving): BigRational
    {
        if ($serving === null) {
            if ($unit !== $basisUnit) {
                throw new InvalidArgumentException('A food-specific equivalent is required for this unit.');
            }

            return $count;
        }

        $portion = self::amount($serving['equivalent_amount']);
        if ($unit === 'portion') {
            return $count->multipliedBy($portion);
        }
        if ($unit !== $serving['measure_unit'] || $serving['measure_amount'] === null
            || ! in_array($unit, FoodServing::measureUnits($basisUnit), true)) {
            throw new InvalidArgumentException('A food-specific equivalent is required for this unit.');
        }

        return $count->multipliedBy($portion)->dividedBy(self::amount($serving['measure_amount']));
    }

    public static function amount(string $value): BigRational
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
