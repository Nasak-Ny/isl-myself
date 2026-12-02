<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\DateDisplay;
use App\Support\FeatureRegistry;
use App\Support\FitnessDashboard;
use App\Support\WorkspaceNavigation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request, WorkspaceNavigation $navigation, FitnessDashboard $fitnessDashboard): View
    {
        /** @var User $user */
        $user = $request->user();
        $localDate = $user->preferences->localDate();
        $domains = $navigation->domainsFor($user);

        return view('dashboard', [
            'displayName' => $user->displayName(),
            'localDate' => $localDate->toDateString(),
            'formattedDate' => DateDisplay::general($localDate),
            'domains' => $domains,
            'fitness' => $fitnessDashboard->summarize($user, $domains[FeatureRegistry::HEALTH_FITNESS] ?? null, $localDate),
        ]);
    }
}
