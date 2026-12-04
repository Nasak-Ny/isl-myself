<?php

namespace Database\Factories;

use App\Models\Food;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Food>
 */
class FoodFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->onboarded(),
            'name' => fake()->words(3, true),
            'category' => 'grains_starches',
            'reference_amount' => '100',
            'reference_unit' => 'g',
            'calories_kcal' => '130',
            'source_type' => 'estimate',
            'is_estimated' => true,
        ];
    }

    public function shared(): static
    {
        return $this->state(fn (): array => [
            'user_id' => null,
            'catalog_key' => fake()->uuid(),
            'source_type' => 'database',
            'source_reference' => 'Fixture composition reference',
        ]);
    }
}
