<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\UserFeaturePreference;
use App\Support\FeatureRegistry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserFeaturePreference>
 */
class UserFeaturePreferenceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'feature_key' => FeatureRegistry::HEALTH_FITNESS,
            'is_enabled' => false,
        ];
    }
}
