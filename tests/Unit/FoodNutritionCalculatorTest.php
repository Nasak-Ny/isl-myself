<?php

use App\Models\Food;
use App\Models\FoodServing;
use App\Support\FoodNutritionCalculator;

function foodForCalculation(array $attributes = []): Food
{
    return (new Food)->forceFill(array_replace([
        'id' => 1, 'reference_amount' => '30', 'reference_unit' => 'g', 'reference_label' => null,
        'calories_kcal' => '112.222', 'protein_g' => '0', 'carbohydrates_g' => null, 'fat_g' => '1.005',
        'source_type' => 'label', 'source_reference' => 'Example ingredient label', 'is_estimated' => false,
    ], $attributes));
}

function portionForCalculation(Food $food, array $attributes = []): FoodServing
{
    return (new FoodServing)->forceFill(array_replace([
        'id' => 4, 'food_id' => $food->id, 'name' => 'Small glass', 'equivalent_amount' => '45', 'name_km' => null,
        'measure_amount' => '40', 'measure_unit' => 'ml', 'source_reference' => 'Measured in the kitchen',
        'is_estimated' => true, ...$food->referenceBasis(),
    ], $attributes));
}

test('direct fractional quantities scale independent nutrients on a non-100 gram basis', function () {
    $result = FoodNutritionCalculator::calculate(foodForCalculation(), '15', 'g');

    expect($result['quantity'])->toBe('15.000')
        ->and($result['equivalent_amount'])->toBe('15.000000')
        ->and($result['reference_basis']['reference_amount'])->toBe('30.000')
        ->and($result['nutrients'])->toBe(['calories_kcal' => '56.111', 'protein_g' => '0.000', 'carbohydrates_g' => null, 'fat_g' => '0.503'])
        ->and($result['food_source'])->toBe(['type' => 'label', 'reference' => 'Example ingredient label', 'is_estimated' => false])
        ->and($result['serving'])->toBeNull()
        ->and($result['is_estimated'])->toBeFalse();
});

test('a declared serving and a millilitre reference each accept their own unit', function (string $unit, string $amount, string $quantity, ?string $label) {
    $food = foodForCalculation(['reference_unit' => $unit, 'reference_amount' => $amount, 'reference_label' => $label]);

    expect(FoodNutritionCalculator::calculate($food, $quantity, $unit)['nutrients']['calories_kcal'])->toBe('56.111');
})->with([
    'volume' => ['ml', '125', '62.5', null],
    'declared serving' => ['serving', '2', '1', 'Packet'],
]);

test('fractional named portions and explicit measured amounts use the same food-specific equivalent', function () {
    $food = foodForCalculation();
    $serving = portionForCalculation($food);
    $named = FoodNutritionCalculator::calculate($food, '0.5', 'portion', $serving);
    $measured = FoodNutritionCalculator::calculate($food, '20', 'ml', $serving);

    expect($named['equivalent_amount'])->toBe('22.500000')
        ->and($named['nutrients']['calories_kcal'])->toBe('84.167')
        ->and($measured['nutrients'])->toBe($named['nutrients'])
        ->and($measured['serving']['source_reference'])->toBe('Measured in the kitchen')
        ->and($measured['serving']['reference_basis'])->toBe($food->referenceBasis())
        ->and($measured['is_estimated'])->toBeTrue();
});

test('rounding the displayed equivalent does not affect nutrient arithmetic', function () {
    $food = foodForCalculation(['reference_amount' => '1', 'calories_kcal' => '90000', 'is_estimated' => true]);
    $serving = portionForCalculation($food, ['equivalent_amount' => '1', 'measure_amount' => '3', 'is_estimated' => false]);

    $result = FoodNutritionCalculator::calculate($food, '1', 'ml', $serving);

    expect($result['equivalent_amount'])->toBe('0.333333')
        ->and($result['nutrients']['calories_kcal'])->toBe('30000.000')
        ->and($result['is_estimated'])->toBeTrue();
});

test('malformed or out-of-range quantities are rejected', function (string $quantity) {
    expect(fn () => FoodNutritionCalculator::calculate(foodForCalculation(), $quantity, 'g'))
        ->toThrow(InvalidArgumentException::class);
})->with(['-1', '0', 'NaN', 'Infinity', '2e2', '0.0001', '10000.001']);

test('no implicit cross-unit or out-of-range conversion is accepted', function () {
    $food = foodForCalculation();
    $serving = portionForCalculation($food, ['measure_amount' => null, 'measure_unit' => null]);

    expect(fn () => FoodNutritionCalculator::calculate($food, '5', 'ml'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => FoodNutritionCalculator::calculate($food, '5', 'ml', $serving))->toThrow(InvalidArgumentException::class)
        ->and(fn () => FoodNutritionCalculator::calculate($food, '300', 'portion', $serving))->toThrow(InvalidArgumentException::class);
});

test('changing the amount of a mass reference or its nutrients preserves its absolute portion weight', function () {
    $food = foodForCalculation();
    $serving = portionForCalculation($food);
    $food->forceFill(['reference_amount' => '100', 'calories_kcal' => '200']);

    expect(FoodNutritionCalculator::calculate($food, '1', 'portion', $serving)['nutrients']['calories_kcal'])->toBe('90.000');
    $food->forceFill(['reference_unit' => 'ml']);
    expect(fn () => FoodNutritionCalculator::calculate($food, '1', 'portion', $serving))->toThrow(InvalidArgumentException::class);
});

test('declared serving definitions and food identities must match', function () {
    $food = foodForCalculation(['reference_unit' => 'serving', 'reference_amount' => '1', 'reference_label' => 'Small pack']);
    $serving = portionForCalculation($food, ['equivalent_amount' => '1.5', 'measure_amount' => null, 'measure_unit' => null]);

    expect(FoodNutritionCalculator::calculate($food, '2', 'portion', $serving)['equivalent_amount'])->toBe('3.000000');
    $food->forceFill(['reference_amount' => '2']);
    expect(fn () => FoodNutritionCalculator::calculate($food, '2', 'portion', $serving))->toThrow(InvalidArgumentException::class);
    $food->forceFill(['reference_amount' => '1', 'reference_label' => 'Large pack']);
    expect(fn () => FoodNutritionCalculator::calculate($food, '2', 'portion', $serving))->toThrow(InvalidArgumentException::class);
    $food->forceFill(['reference_label' => 'Small pack', 'id' => 2]);
    expect(fn () => FoodNutritionCalculator::calculate($food, '2', 'portion', $serving))->toThrow(InvalidArgumentException::class);
});
