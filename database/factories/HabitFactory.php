<?php

namespace Database\Factories;

use App\Models\Habit;
use App\Models\HabitScheduleWindow;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Habit>
 */
class HabitFactory extends Factory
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
            'creation_token' => (string) Str::uuid(),
            'name' => fake()->words(3, true),
            'timezone' => 'Asia/Phnom_Penh',
        ];
    }

    /** @param array<string, mixed> $schedule */
    public function withSchedule(array $schedule = []): static
    {
        return $this->has(HabitScheduleWindow::factory()->state($schedule), 'scheduleWindows');
    }
}
