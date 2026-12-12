<?php

namespace Database\Factories;

use App\Models\CardioActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<CardioActivity> */
class CardioActivityFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->onboarded(),
            'activity_type' => 'running',
            'activity_date' => now()->toDateString(),
            'duration_seconds' => 1800,
            'creation_token' => (string) Str::uuid(),
        ];
    }
}
