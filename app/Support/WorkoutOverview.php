<?php

namespace App\Support;

use App\Models\CardioActivity;
use App\Models\User;
use App\Models\WorkoutSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

/**
 * @phpstan-import-type Domain from WorkspaceNavigation
 * @phpstan-import-type ModuleLink from WorkspaceNavigation
 * @phpstan-import-type Period from MeasurementAnalytics
 * @phpstan-import-type ActivitySummary from WorkoutAnalytics
 * @phpstan-import-type ActivityWeek from WorkoutAnalytics
 * @phpstan-import-type Preview from CardioAnalytics
 *
 * @phpstan-type WorkoutSummary array{
 *     link: ModuleLink, active: ?WorkoutSession, canStart: bool, recent: list<WorkoutSession>,
 *     period: Period, count: int, statistics: ?ActivitySummary, weeks: array<string, ActivityWeek>
 * }
 * @phpstan-type CardioSummary array{link: ModuleLink, canLog: bool, period: Period, units: string, preview: Preview}
 */
final class WorkoutOverview
{
    /**
     * @param  Domain|null  $domain
     * @return array{workouts: WorkoutSummary|null, cardio: CardioSummary|null}
     */
    public function summarize(User $user, ?array $domain, CarbonImmutable $localDate, bool $detailed): array
    {
        $modules = ($domain['link'] ?? null) === null ? [] : array_column($domain['modules'], null, 'route');
        $strength = $modules['fitness.workouts'] ?? null;
        $cardio = $modules['fitness.workouts.cardio'] ?? null;
        $gate = Gate::forUser($user);
        $period = MeasurementAnalytics::preset($localDate, $detailed ? 30 : 7);
        $limit = $detailed ? 3 : 1;

        return [
            'workouts' => $strength !== null && $gate->allows('viewAny', WorkoutSession::class)
                ? $this->strength($user, $strength, $period, $limit, $detailed)
                : null,
            'cardio' => $cardio !== null && $gate->allows('viewAny', CardioActivity::class)
                ? [
                    'link' => $cardio,
                    'canLog' => $gate->allows('create', CardioActivity::class),
                    'period' => $period,
                    'units' => $user->preferences->measurement_system,
                    'preview' => CardioAnalytics::preview($user, $period, $limit),
                ]
                : null,
        ];
    }

    /**
     * @param  ModuleLink  $link
     * @param  Period  $period
     * @return WorkoutSummary
     */
    private function strength(User $user, array $link, array $period, int $limit, bool $detailed): array
    {
        $activity = $detailed ? WorkoutAnalytics::activity($user, $period) : null;
        $active = $user->workoutSessions()->where('active_slot', 1)
            ->select(['id', 'user_id', 'status', 'name', 'workout_date'])
            ->withCount([
                'sets as completed_sets' => fn ($sets) => $sets->where('workout_sets.status', 'completed'),
                'sets as pending_sets' => fn ($sets) => $sets->where('workout_sets.status', 'pending'),
                'sets as skipped_sets' => fn ($sets) => $sets->where('workout_sets.status', 'skipped'),
            ])->first();
        $recent = $user->workoutSessions()->where('status', 'completed')
            ->select(['id', 'name', 'workout_date', 'started_at', 'completed_at'])
            ->withWorkingSetCount()
            ->latest('workout_date')->latest('completed_at')->latest('id')
            ->limit($limit)->get();

        return [
            'link' => $link,
            'active' => $active !== null && Gate::forUser($user)->allows('update', $active) ? $active : null,
            'canStart' => $active === null,
            'recent' => array_values($recent->all()),
            'period' => $period,
            'count' => $activity['summary']['workouts'] ?? WorkoutAnalytics::completedCount($user, $period),
            'statistics' => $activity['summary'] ?? null,
            'weeks' => $activity['weeks'] ?? [],
        ];
    }
}
