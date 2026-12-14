<?php

namespace Database\Factories;

use App\Models\Habit;
use App\Models\HabitScheduleWindow;
use App\Support\HabitCalendar;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HabitScheduleWindow>
 */
class HabitScheduleWindowFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'habit_id' => Habit::factory(),
            'mode' => 'daily',
            'starts_at' => HabitCalendar::now(),
        ];
    }
}
