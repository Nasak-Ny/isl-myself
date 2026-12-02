<?php

namespace Database\Factories;

use App\Models\Exercise;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Exercise>
 */
class ExerciseFactory extends Factory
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
            'name' => fake()->words(3, true),
            'equipment_type' => 'dumbbell',
            'tracking_mode' => 'weight_reps',
            'load_convention' => 'per_dumbbell',
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(fn (Exercise $exercise) => $exercise->syncMuscles(['chest' => 'primary']));
    }

    public function shared(?string $key = null): static
    {
        return $this->state(fn (): array => ['user_id' => null, 'catalog_key' => $key ?? fake()->unique()->slug()]);
    }

    public function archived(): static
    {
        return $this->state(fn (): array => ['archived_at' => now()]);
    }
}
