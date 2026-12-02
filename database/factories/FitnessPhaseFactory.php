<?php

namespace Database\Factories;

use App\Models\FitnessPhase;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FitnessPhase>
 */
class FitnessPhaseFactory extends Factory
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
            'type' => 'general_fitness',
            'title' => fake()->words(3, true),
            'start_date' => now()->toDateString(),
        ];
    }

    public function ended(string $endDate): static
    {
        return $this->state(['end_date' => $endDate, 'ended_at' => now()]);
    }
}
