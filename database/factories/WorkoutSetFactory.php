<?php

namespace Database\Factories;

use App\Models\WorkoutSessionExercise;
use App\Models\WorkoutSet;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WorkoutSet> */
class WorkoutSetFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['workout_session_exercise_id' => WorkoutSessionExercise::factory(), 'position' => 1];
    }

    public function completed(): static
    {
        return $this->state(['status' => 'completed', 'completed_at' => now(), 'load_kg' => '44.00', 'reps' => 10]);
    }
}
