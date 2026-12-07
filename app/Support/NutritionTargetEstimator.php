<?php

namespace App\Support;

use App\Models\NutritionTarget;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * @phpstan-type Inputs array{age: int, height_cm: string, weight_kg: string, coefficient: 'male'|'female', activity_level: key-of<self::MULTIPLIERS>}
 * @phpstan-type Outputs array{calories_kcal: string, protein_g: string, carbohydrates_g: string, fat_g: string}
 * @phpstan-type Snapshot array{
 *     calculator_version: int, safety_policy_version: int, equation: string, inputs: Inputs, activity_multiplier: string,
 *     objective: key-of<self::OBJECTIVES>, ree_kcal: string, tdee_kcal: string, maintenance_kcal: string,
 *     requested_adjustment_kcal: string, applied_adjustment_kcal: string, initial_protein_per_kg: string,
 *     initial_protein_g: string, protein_adjusted: bool, fat_energy_percent: string, outputs: Outputs,
 *     rounding: array{maintenance: string, adjustment: string, macronutrients: string, energy_tolerance_kcal: string}
 * }
 */
final class NutritionTargetEstimator
{
    public const MULTIPLIERS = [
        'sedentary' => '1.200',
        'lightly_active' => '1.375',
        'moderately_active' => '1.550',
        'very_active' => '1.725',
        'extremely_active' => '1.900',
    ];

    public const OBJECTIVES = [
        'fat_loss' => 'Fat loss',
        'maintenance' => 'Weight maintenance',
        'muscle_gain' => 'Muscle gain',
    ];

    /**
     * @param  Inputs  $inputs
     * @param  key-of<self::OBJECTIVES>  $objective
     * @return Snapshot|null
     */
    public function estimate(array $inputs, string $objective): ?array
    {
        $weight = BigDecimal::of($inputs['weight_kg']);
        $height = BigDecimal::of($inputs['height_cm']);

        // Compare weight with BMI × height² in meters to avoid rounding a BMI near a cutoff.
        $squareMeters = $height->withPointMovedLeft(2)->power(2);
        if ($weight->isLessThan($squareMeters->multipliedBy('18.5'))
            || ($objective === 'fat_loss' && $weight->isLessThan($squareMeters->multipliedBy('25')))
            || ($objective === 'muscle_gain' && $weight->isGreaterThanOrEqualTo($squareMeters->multipliedBy('30')))) {
            return null;
        }

        $ree = $weight->multipliedBy(10)->plus($height->multipliedBy('6.25'))
            ->minus(5 * $inputs['age'])->plus($inputs['coefficient'] === 'male' ? 5 : -161);
        $multiplier = self::MULTIPLIERS[$inputs['activity_level']];
        $tdee = $ree->multipliedBy($multiplier);
        $maintenance = $tdee->dividedBy(10, 0, RoundingMode::HalfUp)->multipliedBy(10);
        $requestedAdjustment = match ($objective) {
            'fat_loss' => BigDecimal::min($maintenance->multipliedBy('0.10'), 300)->negated(),
            'muscle_gain' => BigDecimal::min($maintenance->multipliedBy('0.05'), 250),
            'maintenance' => BigDecimal::zero(),
        };
        $appliedAdjustment = $requestedAdjustment->dividedBy(10, 0, RoundingMode::Down)->multipliedBy(10);
        $target = $maintenance->plus($appliedAdjustment);
        $minimum = BigDecimal::max(1500, $ree);
        if ($target->isLessThan($minimum) || $target->isGreaterThan(NutritionTarget::MAX_AMOUNT)) {
            return null;
        }

        $proteinPerKg = $objective === 'maintenance' ? '1.2' : '1.6';
        $initialProtein = $weight->multipliedBy($proteinPerKg);
        $fatCalories = $target->multipliedBy('0.25');
        $fat = $fatCalories->dividedBy(9, 1, RoundingMode::HalfUp);
        $nonfatGrams = $target->minus($fat->multipliedBy(9))->dividedBy(4, 1, RoundingMode::HalfUp);
        $finalEnergy = $fat->multipliedBy(9)->plus($nonfatGrams->multipliedBy(4));
        if ($finalEnergy->isLessThan($minimum)) {
            return null;
        }
        $protein = $this->protein($weight, $initialProtein, $nonfatGrams, $target, $finalEnergy);
        if ($protein === null) {
            return null;
        }
        $carbohydrates = $nonfatGrams->minus($protein);

        return [
            'calculator_version' => 1,
            'safety_policy_version' => 1,
            'equation' => 'mifflin_st_jeor',
            'inputs' => $inputs,
            'activity_multiplier' => $multiplier,
            'objective' => $objective,
            'ree_kcal' => (string) $ree->strippedOfTrailingZeros(),
            'tdee_kcal' => (string) $tdee->strippedOfTrailingZeros(),
            'maintenance_kcal' => (string) $maintenance,
            'requested_adjustment_kcal' => (string) $requestedAdjustment->strippedOfTrailingZeros(),
            'applied_adjustment_kcal' => (string) $appliedAdjustment,
            'initial_protein_per_kg' => $proteinPerKg,
            'initial_protein_g' => (string) $initialProtein->strippedOfTrailingZeros(),
            'protein_adjusted' => ! $protein->isEqualTo($initialProtein->toScale(1, RoundingMode::HalfUp)),
            'fat_energy_percent' => '25',
            'outputs' => [
                'calories_kcal' => (string) $target, 'protein_g' => (string) $protein,
                'carbohydrates_g' => (string) $carbohydrates, 'fat_g' => (string) $fat,
            ],
            'rounding' => [
                'maintenance' => 'nearest_10_half_up', 'adjustment' => 'toward_zero_10',
                'macronutrients' => 'tenths_half_up_with_protein_bounds', 'energy_tolerance_kcal' => '0.2',
            ],
        ];
    }

    private function protein(BigDecimal $weight, BigDecimal $initial, BigDecimal $nonfatGrams, BigDecimal $target, BigDecimal $finalEnergy): ?BigDecimal
    {
        // The interval satisfies both the calorie target and the exact energy of the rounded macros.
        $lesserEnergy = BigDecimal::min($target, $finalEnergy);
        $greaterEnergy = BigDecimal::max($target, $finalEnergy);
        $minimum = BigDecimal::max(
            $weight->multipliedBy('0.8'),
            $greaterEnergy->multipliedBy('0.025'),
            $nonfatGrams->minus($lesserEnergy->multipliedBy('0.1625')),
        )->toScale(1, RoundingMode::Ceiling);
        $maximum = BigDecimal::min(
            $lesserEnergy->multipliedBy('0.075'),
            $nonfatGrams->minus($greaterEnergy->multipliedBy('0.1125')),
        )->toScale(1, RoundingMode::Floor);

        return $minimum->isGreaterThan($maximum) ? null : BigDecimal::max($minimum, BigDecimal::min($maximum, $initial->toScale(1, RoundingMode::HalfUp)));
    }
}
