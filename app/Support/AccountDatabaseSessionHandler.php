<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Session\DatabaseSessionHandler;

final class AccountDatabaseSessionHandler extends DatabaseSessionHandler
{
    /**
     * A request that was already running may reach its first session insert after deletion.
     *
     * @param  string  $sessionId
     * @param  array<string, mixed>  $payload
     */
    protected function performInsert($sessionId, $payload): ?bool
    {
        if (! isset($payload['user_id'])) {
            return parent::performInsert($sessionId, $payload);
        }

        $accounts = (new User)->getConnection();

        return $accounts->transaction(function () use ($sessionId, $payload): ?bool {
            if (User::query()->lockForUpdate()->find($payload['user_id'], ['id']) === null) {
                return false;
            }

            return parent::performInsert($sessionId, $payload);
        });
    }
}
