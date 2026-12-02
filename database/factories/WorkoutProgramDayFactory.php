<?php

namespace Database\Factories;

use App\Models\WorkoutProgram;
use App\Models\WorkoutProgramDay;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WorkoutProgramDay> */
class WorkoutProgramDayFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['workout_program_id' => WorkoutProgram::factory(), 'name' => fake()->words(2, true), 'position' => 1];
    }
}
