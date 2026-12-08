<?php

namespace App\Support;

use Illuminate\Auth\Passwords\PasswordBrokerManager;
use Illuminate\Auth\Passwords\TokenRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AccountPasswordBrokerManager extends PasswordBrokerManager
{
    /** @param array<string, mixed> $config */
    protected function createTokenRepository(array $config): TokenRepositoryInterface
    {
        if (($config['driver'] ?? 'database') !== 'database') {
            return parent::createTokenRepository($config);
        }

        $key = config()->string('app.key');
        if (str_starts_with($key, 'base64:')) {
            $key = base64_decode(substr($key, 7));
        }

        return new AccountResetTokens(
            DB::connection($config['connection'] ?? null),
            Hash::driver(),
            $config['table'],
            $key,
            ($config['expire'] ?? 60) * 60,
            $config['throttle'] ?? 0,
        );
    }
}
