<?php

namespace App\Actions;

use App\Models\User;
use App\Support\AccountAuthentication;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class ManageAccountStatus
{
    public function __construct(private WriteAdminAuditLog $audit) {}

    public function change(int $actorId, int $targetId, bool $suspend, bool $reviewedSuspended, int $reviewedVersion): bool
    {
        return DB::transaction(function () use ($actorId, $targetId, $suspend, $reviewedSuspended, $reviewedVersion): bool {
            $accounts = User::query()->whereKey([$actorId, $targetId])->orderBy('id')->lockForUpdate()
                ->get(['id', 'email_verified_at', 'suspended_at', 'auth_version'])->keyBy('id');
            $actor = $accounts->get($actorId);
            abort_if($actor === null, 403);
            Gate::forUser($actor)->authorize('manage-users');

            $target = $accounts->get($targetId);
            abort_if($target === null, 404);
            if ($actorId === $targetId || $target->adminPermissions()->lockForUpdate()->first(['id']) !== null) {
                throw ValidationException::withMessages(['accountStatus' => __('This account cannot be suspended or reactivated here.')]);
            }

            if ($target->auth_version !== $reviewedVersion || $target->isSuspended() !== $reviewedSuspended) {
                throw ValidationException::withMessages(['accountStatus' => __('This account changed. Reopen its details and review the current status.')]);
            }

            if ($target->isSuspended() === $suspend) {
                return false;
            }

            if (! $target->forceFill([
                'suspended_at' => $suspend ? now() : null,
                'auth_version' => max($target->auth_version + 1, AccountAuthentication::timeVersion()),
                'remember_token' => null,
            ])->save()) {
                throw new RuntimeException('The account status could not be changed.');
            }

            $this->audit->webAccountStatusChange($actorId, $targetId, $suspend);

            return true;
        }, attempts: 3);
    }
}
