<?php

namespace Database\Factories;

use App\Models\FitnessProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FitnessProfile>
 */
class FitnessProfileFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'height_cm' => '170.00',
            'training_experience' => 'beginner',
            'activity_level' => 'lightly_active',
            'training_environment' => 'home',
        ];
    }
}
