<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Fortify\Fortify;
use Laravel\Passkeys\Contracts\PasskeyUser;

final class AccountAuthentication
{
    public const SESSION_VERSION = 'auth.account_version';

    public const TWO_FACTOR_VERSION = 'login.account_version';

    public const PASSKEY_ISSUED_AT = 'auth.passkey_issued_at';

    public static function timeVersion(): int
    {
        return (int) now()->format('Uu');
    }

    public static function bindLogin(Login $event): void
    {
        $request = request();
        if ($event->guard !== 'web' || ! $event->user instanceof User || ! $request->hasSession()) {
            return;
        }

        $user = $event->user;
        $current = User::query()->useWritePdo()->find($user->id, ['id', 'suspended_at', 'auth_version']);
        $session = $request->session();
        $hasStaleChallenge = $request->routeIs('two-factor.login.store')
            && $session->get(self::TWO_FACTOR_VERSION) !== $user->auth_version;
        if ($current === null || $current->isSuspended() || $current->auth_version !== $user->auth_version || $hasStaleChallenge) {
            self::endSession($request, $user);
            throw ValidationException::withMessages([Fortify::username() => trans('auth.failed')]);
        }

        $session->forget(['login.id', 'login.remember', self::TWO_FACTOR_VERSION, self::PASSKEY_ISSUED_AT, 'passkey.verification_options']);
        $session->put(self::SESSION_VERSION, $user->auth_version);
    }

    public static function bindTwoFactorChallenge(TwoFactorAuthenticationChallenged $event): void
    {
        if (request()->hasSession()) {
            request()->session()->put(self::TWO_FACTOR_VERSION, $event->user->auth_version);
        }
    }

    public static function authorizePasskey(Request $request, PasskeyUser $user): bool
    {
        $issuedAt = $request->session()->pull(self::PASSKEY_ISSUED_AT);

        return $user instanceof User && ! $user->isSuspended() && is_int($issuedAt) && $issuedAt > $user->auth_version;
    }

    public static function endSession(Request $request, User $user): void
    {
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        if ($user->preferredLocale() !== null) {
            $request->session()->put('locale', $user->preferredLocale());
        }
    }
}
