<?php

namespace Database\Factories;

use App\Models\Food;
use App\Models\FoodServing;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FoodServing>
 */
class FoodServingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'food_id' => Food::factory()->shared(),
            'name' => fake()->words(3, true),
            'name_key' => fn (array $attributes): string => FoodServing::nameKey($attributes['name']),
            'equivalent_amount' => '200',
            'reference_amount' => '100',
            'reference_unit' => 'g',
            'is_estimated' => true,
        ];
    }
}
