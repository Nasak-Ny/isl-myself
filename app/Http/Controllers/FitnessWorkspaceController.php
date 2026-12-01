<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\FeatureRegistry;
use App\Support\WorkspaceNavigation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class FitnessWorkspaceController extends Controller
{
    public function __invoke(Request $request, WorkspaceNavigation $navigation): View
    {
        /** @var User $user */
        $user = $request->user();
        $domains = $navigation->domainsFor($user);
        $profileLink = array_find(
            $domains[FeatureRegistry::HEALTH_FITNESS]['modules'] ?? [],
            fn (array $module): bool => $module['route'] === 'fitness.profile',
        );

        return view('fitness.index', [
            'domains' => $domains,
            'profileLink' => $profileLink,
            'hasFitnessProfileDetails' => $profileLink !== null && $user->fitnessProfile?->hasDetails() === true,
        ]);
    }
}
