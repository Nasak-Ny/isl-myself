<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\WorkoutProgram;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WorkoutProgram> */
class WorkoutProgramFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->onboarded(),
            'name' => fake()->words(3, true),
        ];
    }

    public function archived(): static
    {
        return $this->state(['archived_at' => now()]);
    }
}
