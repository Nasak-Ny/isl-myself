<?php

namespace App\Actions;

use App\Models\AdminAuditLog;
use App\Support\AdminAuditAction;
use App\Support\AdminCapability;
use App\Support\SharedCatalog;
use RuntimeException;

final class WriteAdminAuditLog
{
    public function consolePermissionChange(AdminAuditAction $action, int $userId, AdminCapability $capability): void
    {
        $this->record([
            'actor_user_id' => null,
            'source' => 'console',
            'action' => $action->value,
            'subject_type' => 'user',
            'subject_id' => $userId,
            'metadata' => ['capability' => $capability->value],
        ]);
    }

    public function webAccountStatusChange(int $actorId, int $userId, bool $suspended): void
    {
        $this->record([
            'actor_user_id' => $actorId,
            'source' => 'web',
            'action' => ($suspended ? AdminAuditAction::AccountSuspended : AdminAuditAction::AccountReactivated)->value,
            'subject_type' => 'user',
            'subject_id' => $userId,
            'metadata' => null,
        ]);
    }

    public function webCatalogChange(int $actorId, AdminAuditAction $action, SharedCatalog $catalog, int $id): void
    {
        $this->record([
            'actor_user_id' => $actorId,
            'source' => 'web',
            'action' => $action->value,
            'subject_type' => $catalog->subject(),
            'subject_id' => $id,
            'metadata' => null,
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function record(array $attributes): void
    {
        $event = AdminAuditLog::query()->forceCreate($attributes);
        if (! $event->exists) {
            throw new RuntimeException('The administrative audit record could not be written.');
        }
    }
}
