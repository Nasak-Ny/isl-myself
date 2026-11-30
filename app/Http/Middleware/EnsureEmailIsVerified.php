<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified as FrameworkEmailVerification;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEmailIsVerified
{
    public function __construct(private FrameworkEmailVerification $verification) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, ?string $redirectToRoute = null): ?Response
    {
        if (app()->isLocal() && $request->user() !== null) {
            return $next($request);
        }

        return $this->verification->handle($request, $next, $redirectToRoute);
    }
}
