<?php

namespace Database\Factories;

use App\Models\NutritionTarget;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<NutritionTarget> */
class NutritionTargetFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->onboarded(),
            'effective_from' => today()->toDateString(),
            'calories_kcal' => '2000',
            'protein_g' => null,
            'carbohydrates_g' => null,
            'fat_g' => null,
            'creation_token' => (string) Str::uuid(),
        ];
    }
}
