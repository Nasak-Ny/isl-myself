<?php

namespace Database\Factories;

use App\Models\AdminAuditLog;
use App\Models\User;
use App\Support\AdminAuditAction;
use App\Support\AdminCapability;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AdminAuditLog>
 */
class AdminAuditLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'actor_user_id' => null,
            'source' => 'console',
            'action' => AdminAuditAction::CapabilityGranted->value,
            'subject_type' => 'user',
            'subject_id' => User::factory(),
            'metadata' => ['capability' => AdminCapability::ManageUsers->value],
        ];
    }
}
