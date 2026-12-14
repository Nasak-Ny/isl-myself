<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\FeatureRegistry;
use App\Support\WorkoutOverview;
use App\Support\WorkspaceNavigation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class WorkoutOverviewController extends Controller
{
    public function __invoke(Request $request, WorkspaceNavigation $navigation, WorkoutOverview $overview): View
    {
        /** @var User $user */
        $user = $request->user();
        $domains = $navigation->domainsFor($user);

        return view('fitness.workout-overview', [
            'domains' => $domains,
            'training' => $overview->summarize($user, $domains[FeatureRegistry::HEALTH_FITNESS] ?? null, $user->preferences->localDate(), detailed: true),
        ]);
    }
}
