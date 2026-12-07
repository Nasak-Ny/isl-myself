<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\AccountAuthentication;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceAccountSession
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');
        $session = $request->session();
        $user = $guard->user();

        if ($user instanceof User
            && ($user->isSuspended() || ($session->has($guard->getName()) && $session->get(AccountAuthentication::SESSION_VERSION) !== $user->auth_version))) {
            AccountAuthentication::endSession($request, $user);
            if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
                abort($user->isSuspended() ? 403 : 401);
            }

            return redirect()->route($user->isSuspended() ? 'account.suspended' : 'login');
        }

        if ($request->routeIs('two-factor.login', 'two-factor.login.store')) {
            $pendingId = $session->get('login.id');
            $pending = is_int($pendingId) ? User::query()->useWritePdo()->find($pendingId, ['id', 'suspended_at', 'auth_version']) : null;
            if ($pending === null || $pending->isSuspended() || $session->get(AccountAuthentication::TWO_FACTOR_VERSION) !== $pending->auth_version) {
                $session->forget(['login.id', 'login.remember', AccountAuthentication::TWO_FACTOR_VERSION]);
                if ($request->expectsJson()) {
                    abort(422, __('Your sign-in attempt expired. Please sign in again.'));
                }

                return redirect()->route('login');
            }
        }

        if ($request->routeIs('passkey.login-options')) {
            $session->put(AccountAuthentication::PASSKEY_ISSUED_AT, AccountAuthentication::timeVersion());
        }

        return $next($request);
    }
}
