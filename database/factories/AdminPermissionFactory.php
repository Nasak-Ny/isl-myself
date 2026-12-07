<?php

namespace Database\Factories;

use App\Models\AdminPermission;
use App\Models\User;
use App\Support\AdminCapability;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AdminPermission>
 */
class AdminPermissionFactory extends Factory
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
            'capability' => AdminCapability::ManageUsers->value,
        ];
    }
}
