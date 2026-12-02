<?php

namespace Database\Factories;

use App\Models\Exercise;
use App\Models\WorkoutProgramDay;
use App\Models\WorkoutProgramExercise;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WorkoutProgramExercise> */
class WorkoutProgramExerciseFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'workout_program_day_id' => WorkoutProgramDay::factory(),
            'exercise_id' => Exercise::factory()->shared(),
            'position' => 1,
            'tracking_mode' => 'weight_reps',
            'load_convention' => 'per_dumbbell',
            'equipment_type' => 'dumbbell',
            'planned_sets' => 3,
            'planned_reps_min' => 8,
            'planned_reps_max' => 10,
        ];
    }
}
