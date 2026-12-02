<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\FeatureRegistry;
use App\Support\FitnessDashboard;
use App\Support\WorkspaceNavigation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class FitnessWorkspaceController extends Controller
{
    public function __invoke(Request $request, WorkspaceNavigation $navigation, FitnessDashboard $fitnessDashboard): View
    {
        /** @var User $user */
        $user = $request->user();
        $domains = $navigation->domainsFor($user);

        return view('fitness.index', [
            'domains' => $domains,
            'fitness' => $fitnessDashboard->summarize($user, $domains[FeatureRegistry::HEALTH_FITNESS] ?? null, workspace: true),
        ]);
    }
}
