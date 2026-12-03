<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\WorkoutSession;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<WorkoutSession> */
class WorkoutSessionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->onboarded(),
            'name' => fake()->words(3, true),
            'workout_date' => today()->toDateString(),
            'timezone' => config('app.timezone'),
            'started_at' => now(),
            'creation_token' => (string) Str::uuid(),
        ];
    }

    public function completed(): static
    {
        return $this->state(['status' => 'completed', 'started_at' => now()->subHour(), 'completed_at' => now()]);
    }
}
