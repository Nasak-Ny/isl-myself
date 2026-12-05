<?php

namespace Database\Factories;

use App\Models\Food;
use App\Models\FoodDiaryEntry;
use App\Models\User;
use App\Support\FoodNutritionCalculator;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<FoodDiaryEntry> */
class FoodDiaryEntryFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->onboarded(),
            'food_id' => Food::factory()->shared(),
            'diary_date' => today()->toDateString(),
            'meal_type' => 'breakfast',
            'creation_token' => (string) Str::uuid(),
            'food_snapshot' => fn (array $attributes): array => FoodNutritionCalculator::foodSnapshot(Food::query()->whereKey($attributes['food_id'])->firstOrFail()),
            'quantity' => '100',
            'quantity_unit' => 'g',
            'equivalent_amount' => '100',
            'calories_kcal' => '130',
            'is_estimated' => true,
        ];
    }
}
