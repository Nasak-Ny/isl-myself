<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEligibilityAcknowledged
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $user->hasAcknowledgedEligibility()) {
            abort_if($request->expectsJson() || $request->hasHeader('X-Livewire'), 403, __('policies.confirmation_required'));

            return redirect()->route('eligibility.show');
        }

        return $next($request);
    }
}
