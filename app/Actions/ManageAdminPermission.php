<?php

namespace App\Actions;

use App\Models\User;
use App\Support\AdminAuditAction;
use App\Support\AdminCapability;
use DomainException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class ManageAdminPermission
{
    public function __construct(private WriteAdminAuditLog $audit) {}

    public function change(int $userId, AdminCapability $capability, AdminAuditAction $action): bool
    {
        return DB::transaction(function () use ($userId, $capability, $action): bool {
            $user = User::query()->lockForUpdate()->find($userId, ['id', 'email_verified_at', 'suspended_at']);
            if ($user === null) {
                throw new DomainException('That account no longer exists.');
            }

            $granting = match ($action) {
                AdminAuditAction::CapabilityGranted => true,
                AdminAuditAction::CapabilityRevoked => false,
                default => throw new DomainException('Unsupported administrative permission operation.'),
            };
            if ($granting && $user->isSuspended()) {
                throw new DomainException('Reactivate this account before granting an administrative capability.');
            }
            if ($granting && ! $user->hasVerifiedEmail()) {
                throw new DomainException('The account must have a verified email address before it can receive a capability.');
            }

            $permissions = $user->adminPermissions();
            $permission = $permissions->where('capability', $capability->value)->first(['id', 'capability']);

            // MariaDB may match unknown values under a case-insensitive collation.
            if ($permission !== null && $permission->capability !== $capability->value) {
                if (! $granting) {
                    return false;
                }

                throw new DomainException('An unsupported stored capability conflicts with this grant.');
            }

            if ($granting === ($permission !== null)) {
                return false;
            }

            if ($granting) {
                $changed = $user->adminPermissions()->forceCreate(['capability' => $capability->value])->exists;
            } else {
                $changed = $permission?->delete() === true;
            }

            if (! $changed) {
                throw new RuntimeException('The administrative capability could not be changed.');
            }

            $this->audit->consolePermissionChange($action, $userId, $capability);

            return true;
        }, attempts: 3);
    }
}
