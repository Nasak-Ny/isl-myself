<?php

namespace Database\Factories;

use App\Models\RecoveryEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RecoveryEntry> */
class RecoveryEntryFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->onboarded(),
            'recovery_date' => today()->toDateString(),
            'sleep_duration_seconds' => 28800,
        ];
    }
}
