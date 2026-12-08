<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AccountEligibility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AccountEligibilityController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $owner = $request->user();
        abort_unless($owner instanceof User, 403);

        $request->validate(AccountEligibility::rules(), AccountEligibility::messages());

        $owner->getConnection()->transaction(function () use ($owner): void {
            $current = $owner->newQuery()->lockForUpdate()->find($owner->id);
            abort_if($current === null || $current->isSuspended() || $current->auth_version !== $owner->auth_version, 403);

            if (! $current->hasAcknowledgedEligibility()) {
                $current->acknowledgeEligibility()->save();
            }
        }, attempts: 3);

        return redirect()->route('dashboard', status: 303);
    }
}
