<?php

namespace Database\Factories;

use App\Models\Goal;
use App\Models\User;
use App\Support\FeatureRegistry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Goal>
 */
class GoalFactory extends Factory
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
            'domain_key' => FeatureRegistry::HEALTH_FITNESS,
            'title' => fake()->sentence(4),
            'kind' => 'custom',
            'status' => 'active',
            'start_date' => now()->toDateString(),
        ];
    }
}
