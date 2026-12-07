<?php

use App\Support\NutritionTargetEstimator;

function estimateInputs(array $overrides = []): array
{
    return array_replace([
        'age' => 30, 'height_cm' => '180', 'weight_kg' => '85',
        'coefficient' => 'male', 'activity_level' => 'moderately_active',
    ], $overrides);
}

test('the calculator applies each activity multiplier to unrounded resting energy', function (string $level, string $multiplier, string $tdee, string $maintenance) {
    $estimate = (new NutritionTargetEstimator)->estimate(estimateInputs(['activity_level' => $level]), 'maintenance');

    expect($estimate)->toMatchArray(['ree_kcal' => '1830', 'activity_multiplier' => $multiplier, 'tdee_kcal' => $tdee, 'maintenance_kcal' => $maintenance]);
})->with([
    'sedentary' => ['sedentary', '1.200', '2196', '2200'],
    'lightly active' => ['lightly_active', '1.375', '2516.25', '2520'],
    'moderately active' => ['moderately_active', '1.550', '2836.5', '2840'],
    'very active' => ['very_active', '1.725', '3156.75', '3160'],
    'extremely active' => ['extremely_active', '1.900', '3477', '3480'],
]);

test('the female coefficient and halfway maintenance rounding are reproducible', function () {
    $calculator = new NutritionTargetEstimator;

    expect($calculator->estimate(estimateInputs(['coefficient' => 'female']), 'maintenance'))->toMatchArray([
        'ree_kcal' => '1664', 'tdee_kcal' => '2579.2', 'maintenance_kcal' => '2580',
    ])->and($calculator->estimate(estimateInputs(['weight_kg' => '82', 'activity_level' => 'lightly_active']), 'maintenance'))
        ->toMatchArray(['tdee_kcal' => '2475', 'maintenance_kcal' => '2480']);
});

test('objective outputs retain decimal precision and satisfy the energy distribution', function (string $objective, string $requested, string $applied, array $outputs) {
    $result = (new NutritionTargetEstimator)->estimate(estimateInputs(), $objective);

    expect($result)->toMatchArray(['requested_adjustment_kcal' => $requested, 'applied_adjustment_kcal' => $applied, 'outputs' => $outputs]);
    $protein = 4 * (float) $result['outputs']['protein_g'];
    $carbohydrates = 4 * (float) $result['outputs']['carbohydrates_g'];
    $fat = 9 * (float) $result['outputs']['fat_g'];
    $energy = $protein + $carbohydrates + $fat;
    expect(abs($energy - (float) $outputs['calories_kcal']))->toBeLessThanOrEqual(0.20001)
        ->and($protein / $energy)->toBeGreaterThanOrEqual(0.10)->toBeLessThanOrEqual(0.30)
        ->and($carbohydrates / $energy)->toBeGreaterThanOrEqual(0.45)->toBeLessThanOrEqual(0.65)
        ->and($fat / $energy)->toBeGreaterThanOrEqual(0.20)->toBeLessThanOrEqual(0.35);
})->with([
    'fat loss' => ['fat_loss', '-284', '-280', ['calories_kcal' => '2560', 'protein_g' => '136.0', 'carbohydrates_g' => '344.0', 'fat_g' => '71.1']],
    'weight maintenance' => ['maintenance', '0', '0', ['calories_kcal' => '2840', 'protein_g' => '102.0', 'carbohydrates_g' => '430.5', 'fat_g' => '78.9']],
    'muscle gain' => ['muscle_gain', '142', '140', ['calories_kcal' => '2980', 'protein_g' => '136.0', 'carbohydrates_g' => '422.7', 'fat_g' => '82.8']],
]);

test('absolute adjustment limits apply and protein can be adjusted within the rounded constraints', function () {
    $calculator = new NutritionTargetEstimator;

    expect($calculator->estimate(estimateInputs(['weight_kg' => '120', 'height_cm' => '190', 'activity_level' => 'very_active']), 'fat_loss'))
        ->toMatchArray(['requested_adjustment_kcal' => '-300', 'applied_adjustment_kcal' => '-300'])
        ->and($calculator->estimate(estimateInputs(['weight_kg' => '165', 'height_cm' => '240', 'age' => 25, 'activity_level' => 'extremely_active']), 'muscle_gain'))
        ->toMatchArray(['requested_adjustment_kcal' => '250', 'applied_adjustment_kcal' => '250']);

    $adjusted = $calculator->estimate(estimateInputs([
        'weight_kg' => '110', 'height_cm' => '170', 'age' => 60, 'coefficient' => 'female', 'activity_level' => 'sedentary',
    ]), 'fat_loss');
    expect($adjusted)->toMatchArray(['initial_protein_g' => '176', 'protein_adjusted' => true])
        ->and((float) $adjusted['outputs']['protein_g'])->toBeGreaterThanOrEqual(88.0)->toBeLessThan(138.0);
});

test('product BMI thresholds use the exact reviewed height and weight', function (string $weight, string $objective, bool $allowed) {
    $result = (new NutritionTargetEstimator)->estimate(estimateInputs(['weight_kg' => $weight]), $objective);

    expect($result !== null)->toBe($allowed);
})->with([
    'below 18.5' => ['59.939999', 'maintenance', false],
    'at 18.5' => ['59.94', 'maintenance', true],
    'below 25' => ['80.999999', 'fat_loss', false],
    'at 25' => ['81', 'fat_loss', true],
    'below 30' => ['97.199999', 'muscle_gain', true],
    'at 30' => ['97.2', 'muscle_gain', false],
]);

test('the calculator declines low energy and a distribution that cannot meet the protein floor', function () {
    $calculator = new NutritionTargetEstimator;

    expect($calculator->estimate(estimateInputs([
        'weight_kg' => '47', 'height_cm' => '150', 'age' => 78, 'coefficient' => 'female', 'activity_level' => 'sedentary',
    ]), 'maintenance'))->toBeNull()
        ->and($calculator->estimate(estimateInputs([
            'weight_kg' => '160', 'height_cm' => '75', 'age' => 78, 'coefficient' => 'female', 'activity_level' => 'sedentary',
        ]), 'fat_loss'))->toBeNull();
});

test('the calorie floor includes 1500 and protein can be adjusted upward', function () {
    $calculator = new NutritionTargetEstimator;
    $floorCase = ['height_cm' => '150', 'age' => 55, 'coefficient' => 'female', 'activity_level' => 'sedentary'];

    expect($calculator->estimate(estimateInputs(['weight_kg' => '74.4', ...$floorCase]), 'maintenance'))->toBeNull()
        ->and($calculator->estimate(estimateInputs(['weight_kg' => '74.6', ...$floorCase]), 'maintenance')['outputs']['calories_kcal'])->toBe('1500');

    $adjusted = $calculator->estimate(estimateInputs([
        'weight_kg' => '50', 'height_cm' => '160', 'age' => 19, 'activity_level' => 'extremely_active',
    ]), 'maintenance');
    expect($adjusted)->toMatchArray(['initial_protein_g' => '60', 'protein_adjusted' => true])
        ->and($adjusted['outputs']['protein_g'])->toBe('67.1');
});
