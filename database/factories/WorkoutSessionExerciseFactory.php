<?php

namespace Database\Factories;

use App\Models\Exercise;
use App\Models\WorkoutSession;
use App\Models\WorkoutSessionExercise;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WorkoutSessionExercise> */
class WorkoutSessionExerciseFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'workout_session_id' => WorkoutSession::factory(),
            'exercise_id' => Exercise::factory()->shared(),
            'exercise_name' => 'Bench press',
            'position' => 1,
            'tracking_mode' => 'weight_reps',
            'equipment_type' => 'barbell',
            'load_convention' => 'total_weight',
        ];
    }
}
