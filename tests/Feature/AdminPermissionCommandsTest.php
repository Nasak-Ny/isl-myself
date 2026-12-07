<?php

use App\Actions\ManageAdminPermission;
use App\Models\AdminAuditLog;
use App\Models\AdminPermission;
use App\Models\User;
use App\Support\AdminAuditAction;
use App\Support\AdminCapability;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Event;

test('console grants and revokes are audited once and support independent capabilities', function () {
    $user = User::factory()->create();
    $args = ['user' => (string) $user->id, 'capability' => 'manage_shared_catalogs'];
    $grant = "Grant manage_shared_catalogs for account ID {$user->id}?";
    $revoke = "Revoke manage_shared_catalogs for account ID {$user->id}?";

    $this->artisan('admin:grant', $args)->expectsConfirmation($grant, 'yes')->expectsOutput('Capability granted.')->assertSuccessful();
    $this->artisan('admin:grant', $args)->expectsConfirmation($grant, 'yes')->expectsOutput('No change was needed.')->assertSuccessful();
    $this->artisan('admin:permissions', ['user' => (string) $user->id])
        ->expectsOutput("Account ID {$user->id}")->expectsOutput('manage_shared_catalogs')->doesntExpectOutputToContain($user->email)->assertSuccessful();
    expect($user->adminCapabilities())->toBe([AdminCapability::ManageSharedCatalogs]);
    $this->assertDatabaseCount('admin_permissions', 1);

    $this->artisan('admin:revoke', $args)->expectsConfirmation($revoke, 'yes')->expectsOutput('Capability revoked.')->assertSuccessful();
    $this->artisan('admin:revoke', $args)->expectsConfirmation($revoke, 'yes')->expectsOutput('No change was needed.')->assertSuccessful();
    $this->assertDatabaseEmpty('admin_permissions');
    $events = AdminAuditLog::query()->orderBy('id')->get();
    expect($events->pluck('action')->all())->toBe(['capability_granted', 'capability_revoked']);
    foreach ($events as $event) {
        expect($event->only(['actor_user_id', 'source', 'subject_type', 'subject_id', 'metadata']))->toBe([
            'actor_user_id' => null, 'source' => 'console', 'subject_type' => 'user',
            'subject_id' => $user->id, 'metadata' => ['capability' => 'manage_shared_catalogs'],
        ]);
    }
});

test('commands reject invalid account identifiers and unknown capabilities', function () {
    $user = User::factory()->create();
    foreach (['0', '001', '987654321', $user->email, '99999999999999999999999'] as $identity) {
        $this->artisan('admin:grant', ['user' => $identity, 'capability' => 'manage_users'])->assertExitCode(Command::INVALID);
        $this->artisan('admin:permissions', ['user' => $identity])->assertExitCode(Command::INVALID);
    }
    foreach (['MANAGE_USERS', 'manage_users ', 'manage_everything'] as $invalid) {
        $this->artisan('admin:revoke', ['user' => (string) $user->id, 'capability' => $invalid])->assertExitCode(Command::INVALID);
    }
    $this->assertDatabaseEmpty('admin_permissions');
    $this->assertDatabaseEmpty('admin_audit_logs');
});

test('unverified accounts cannot be granted a capability but can be revoked', function () {
    $user = User::factory()->unverified()->create();
    $args = ['user' => (string) $user->id, 'capability' => 'manage_users'];

    $this->artisan('admin:grant', $args)->expectsOutputToContain('verified email address')->assertFailed();
    $this->assertDatabaseEmpty('admin_audit_logs');
    AdminPermission::factory()->for($user)->create();
    $this->artisan('admin:permissions', ['user' => $args['user']])
        ->expectsOutput('Email verification required for administrative access.')->assertSuccessful();
    $this->artisan('admin:revoke', $args)->expectsConfirmation("Revoke manage_users for account ID {$user->id}?", 'yes')->assertSuccessful();
    $this->assertDatabaseEmpty('admin_permissions');
    $this->assertDatabaseCount('admin_audit_logs', 1);
});

test('cancelling or disabling interaction leaves permissions and audit history untouched', function () {
    $user = User::factory()->create();
    $args = ['user' => (string) $user->id, 'capability' => 'manage_users'];
    $this->artisan('admin:grant', $args)->expectsConfirmation("Grant manage_users for account ID {$user->id}?", 'no')
        ->expectsOutput('Cancelled. No capability was changed.')->assertFailed();
    $this->artisan('admin:grant', [...$args, '--no-interaction' => true])->assertFailed();
    $this->assertDatabaseEmpty('admin_permissions');

    AdminPermission::factory()->for($user)->create();
    $this->artisan('admin:revoke', $args)->expectsConfirmation("Revoke manage_users for account ID {$user->id}?", 'no')->assertFailed();
    $this->assertDatabaseCount('admin_permissions', 1);
    $this->assertDatabaseEmpty('admin_audit_logs');
});

test('an audit failure rolls back a capability change', function (string $operation, int $expected) {
    $user = User::factory()->create();
    if ($operation === 'revoke') {
        AdminPermission::factory()->for($user)->create();
    }
    Event::listen('eloquent.creating: '.AdminAuditLog::class, fn (): bool => false);
    $args = ['user' => (string) $user->id, 'capability' => 'manage_users'];

    $this->artisan('admin:'.$operation, $args)->expectsConfirmation(ucfirst($operation)." manage_users for account ID {$user->id}?", 'yes')
        ->expectsOutput('The capability change could not be saved.')->assertFailed();
    $this->assertDatabaseCount('admin_permissions', $expected);
    $this->assertDatabaseEmpty('admin_audit_logs');
})->with([
    'grant' => ['grant', 0],
    'revoke' => ['revoke', 1],
]);

test('service verifies the latest email state inside the mutation', function () {
    $user = User::factory()->create();
    User::query()->whereKey($user->id)->update(['email_verified_at' => null]);

    expect(fn () => app(ManageAdminPermission::class)->change($user->id, AdminCapability::ManageUsers, AdminAuditAction::CapabilityGranted))
        ->toThrow(DomainException::class, 'verified email address');
    $this->assertDatabaseEmpty('admin_permissions');
    $this->assertDatabaseEmpty('admin_audit_logs');
});

test('permissions are unique and account deletion clears grants and only the audit actor reference', function () {
    $user = User::factory()->create();
    AdminPermission::factory()->for($user)->create();
    expect(fn () => AdminPermission::factory()->for($user)->create())->toThrow(UniqueConstraintViolationException::class);
    $audit = AdminAuditLog::factory()->for($user, 'actor')->create(['subject_id' => $user->id, 'source' => 'account']);

    $user->delete();

    $this->assertDatabaseEmpty('admin_permissions');
    expect($audit->fresh()->actor_user_id)->toBeNull()
        ->and($audit->fresh()->subject_id)->toBe($user->id)
        ->and(fn () => $audit->forceFill(['source' => 'changed'])->save())->toThrow(LogicException::class)
        ->and(fn () => $audit->delete())->toThrow(LogicException::class);
});
