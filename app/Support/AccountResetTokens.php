<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Auth\Passwords\DatabaseTokenRepository;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Validation\ValidationException;

final class AccountResetTokens extends DatabaseTokenRepository
{
    public function create(CanResetPassword $user): string
    {
        if (! $user instanceof User) {
            return parent::create($user);
        }

        return $user->getConnection()->transaction(function () use ($user): string {
            $current = User::query()->lockForUpdate()->find($user->id, ['id', 'email']);
            if ($current === null || $current->email !== $user->email) {
                throw ValidationException::withMessages(['email' => trans('passwords.user')]);
            }

            return parent::create($current);
        });
    }

    public function delete(CanResetPassword $user): void
    {
        if (! $user instanceof User) {
            parent::delete($user);

            return;
        }

        $user->getConnection()->transaction(function () use ($user): void {
            $current = User::query()->lockForUpdate()->find($user->id, ['id', 'email']);
            if ($current !== null && $current->email === $user->email) {
                parent::delete($current);
            }
        });
    }
}
