<?php

use App\Actions\ManageAdminPermission;
use App\Models\User;
use App\Support\AdminAuditAction;
use App\Support\AdminCapability;
use Illuminate\Console\Command;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('photos:cleanup')->everyFifteenMinutes()->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

$findAdminAccount = static function (string $input): ?User {
    $id = filter_var($input, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    return $id === false || (string) $id !== $input ? null : User::query()->find($id, ['id', 'email_verified_at']);
};

foreach (['grant' => AdminAuditAction::CapabilityGranted, 'revoke' => AdminAuditAction::CapabilityRevoked] as $operation => $action) {
    Artisan::command("admin:$operation {user : Numeric account ID} {capability : Supported capability key}",
        function (string $user, string $capability, ManageAdminPermission $permissions) use ($operation, $action, $findAdminAccount): int {
            $selected = AdminCapability::tryFrom($capability);
            if ($selected === null) {
                $this->error('Choose a supported capability: '.implode(', ', array_column(AdminCapability::cases(), 'value')).'.');

                return Command::INVALID;
            }

            try {
                $account = $findAdminAccount($user);
                if ($account === null) {
                    $this->error('Enter the numeric ID of an existing account.');

                    return Command::INVALID;
                }

                if ($action === AdminAuditAction::CapabilityGranted && ! $account->hasVerifiedEmail()) {
                    $this->error('The account must have a verified email address before it can receive a capability.');

                    return Command::FAILURE;
                }

                if (! $this->input->isInteractive() || ! $this->confirm(ucfirst($operation)." {$selected->value} for account ID {$account->id}?")) {
                    $this->warn('Cancelled. No capability was changed.');

                    return Command::FAILURE;
                }

                $changed = $permissions->change($account->id, $selected, $action);
            } catch (DomainException $exception) {
                $this->error($exception->getMessage());

                return Command::FAILURE;
            } catch (RuntimeException) {
                $this->error('The capability change could not be saved.');

                return Command::FAILURE;
            }

            $this->info(match (true) {
                ! $changed => 'No change was needed.',
                $operation === 'grant' => 'Capability granted.',
                default => 'Capability revoked.',
            });

            return Command::SUCCESS;
        })->purpose(ucfirst($operation).' an administrative capability');
}

Artisan::command('admin:permissions {user : Numeric account ID}', function (string $user) use ($findAdminAccount): int {
    try {
        $account = $findAdminAccount($user);
        if ($account === null) {
            $this->error('Enter the numeric ID of an existing account.');

            return Command::INVALID;
        }

        $capabilities = $account->adminCapabilities();
    } catch (RuntimeException) {
        $this->error('The capabilities could not be read.');

        return Command::FAILURE;
    }

    $this->line("Account ID {$account->id}");
    $this->line($account->hasVerifiedEmail() ? 'Email verified.' : 'Email verification required for administrative access.');
    $this->line($capabilities === [] ? 'No supported administrative capabilities.' : implode(PHP_EOL, array_column($capabilities, 'value')));

    return Command::SUCCESS;
})->purpose('List supported administrative capabilities held by an account');
