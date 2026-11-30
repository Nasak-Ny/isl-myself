<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $guestLocale = $request->session()->get('locale');
        $sessionLocale = is_string($guestLocale) && array_key_exists($guestLocale, config('app.supported_locales'))
            ? $guestLocale
            : config('app.fallback_locale');

        app()->setLocale(($user instanceof User ? $user->preferredLocale() : null) ?? $sessionLocale);

        return $next($request);
    }
}
