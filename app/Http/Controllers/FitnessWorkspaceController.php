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
        $modules = $domains[FeatureRegistry::HEALTH_FITNESS]['modules'] ?? [];
        $profileLink = array_find($modules, fn (array $module): bool => $module['route'] === 'fitness.profile');
        $goalsLink = array_find($modules, fn (array $module): bool => $module['route'] === 'fitness.goals');
        $phasesLink = array_find($modules, fn (array $module): bool => $module['route'] === 'fitness.phases');
        $bodyProgressLink = array_find($modules, fn (array $module): bool => $module['route'] === 'fitness.body-progress');

        return view('fitness.index', [
            'domains' => $domains,
            'profileLink' => $profileLink,
            'hasFitnessProfileDetails' => $profileLink !== null && $user->fitnessProfile?->hasDetails() === true,
            'goalsLink' => $goalsLink,
            'activeGoalCount' => $goalsLink === null ? null : $user->goals()->fitness()->where('status', 'active')->count(),
            'phasesLink' => $phasesLink,
            'currentPhase' => $phasesLink === null ? null : $user->fitnessPhases()->active()->first(),
            'bodyProgressLink' => $bodyProgressLink,
            'latestMeasurementDate' => $bodyProgressLink === null ? null : $user->bodyMeasurements()->recent()->first()?->measurement_date,
        ]);
    }
}
