<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\DateDisplay;
use App\Support\WorkspaceNavigation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request, WorkspaceNavigation $navigation): View
    {
        /** @var User $user */
        $user = $request->user();
        $localDate = $user->preferences->localDate();

        return view('dashboard', [
            'displayName' => $user->displayName(),
            'localDate' => $localDate->toDateString(),
            'formattedDate' => DateDisplay::general($localDate),
            'domains' => $navigation->domainsFor($user),
        ]);
    }
}
