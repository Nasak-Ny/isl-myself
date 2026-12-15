<?php

namespace Database\Factories;

use App\Models\Supplement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Supplement> */
class SupplementFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->onboarded(), 'creation_token' => (string) Str::uuid(),
            'name' => fake()->words(2, true), 'default_amount' => '1.000', 'unit' => 'capsule',
            'timezone' => 'Asia/Phnom_Penh',
        ];
    }
}
