<?php

namespace App\Http\Controllers;

use App\Models\Habit;
use App\Models\JournalEntry;
use App\Models\User;
use App\Support\DateDisplay;
use App\Support\FeatureRegistry;
use App\Support\FitnessDashboard;
use App\Support\WorkspaceNavigation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DashboardController extends Controller
{
    public function __invoke(Request $request, WorkspaceNavigation $navigation, FitnessDashboard $fitnessDashboard): View
    {
        /** @var User $user */
        $user = $request->user();
        $localDate = $user->preferences->localDate();
        $domains = $navigation->domainsFor($user);
        $journal = $domains[FeatureRegistry::DAILY_JOURNAL]['link'] ?? null;

        return view('dashboard', [
            'displayName' => $user->displayName(),
            'localDate' => $localDate->toDateString(),
            'formattedDate' => DateDisplay::general($localDate),
            'domains' => $domains,
            'showHabits' => ($domains[FeatureRegistry::HABITS]['link'] ?? null) !== null
                && Gate::forUser($user)->allows('viewAny', Habit::class),
            'fitness' => $fitnessDashboard->summarize($user, $domains[FeatureRegistry::HEALTH_FITNESS] ?? null, $localDate),
            'journal' => $journal !== null && Gate::forUser($user)->allows('viewAny', JournalEntry::class)
                ? ['link' => $journal, 'saved' => $user->journalEntries()->where('journal_date', $localDate->toDateString())->exists()]
                : null,
        ]);
    }
}
