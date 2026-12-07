<?php

namespace App\Actions;

use App\Models\AdminAuditLog;
use App\Support\AdminAuditAction;
use App\Support\AdminCapability;
use RuntimeException;

final class WriteAdminAuditLog
{
    public function consolePermissionChange(AdminAuditAction $action, int $userId, AdminCapability $capability): void
    {
        $event = AdminAuditLog::query()->forceCreate([
            'actor_user_id' => null,
            'source' => 'console',
            'action' => $action->value,
            'subject_type' => 'user',
            'subject_id' => $userId,
            'metadata' => ['capability' => $capability->value],
        ]);

        if (! $event->exists) {
            throw new RuntimeException('The administrative audit record could not be written.');
        }
    }
}
