<?php

namespace App\Support;

use App\Models\BodyMeasurement;
use App\Models\CardioActivity;
use App\Models\FoodDiaryEntry;
use App\Models\Goal;
use App\Models\Habit;
use App\Models\User;
use App\Models\WorkoutSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

/**
 * @phpstan-import-type Domain from WorkspaceNavigation
 * @phpstan-import-type ModuleLink from WorkspaceNavigation
 * @phpstan-import-type Summary from FoodDiaryTotals as DiaryTotals
 * @phpstan-import-type Comparison from NutritionTargetComparison
 * @phpstan-import-type Preview from CardioAnalytics
 * @phpstan-import-type Summary from RecoveryDashboard as RecoverySummary
 * @phpstan-import-type Day from SupplementDashboard as SupplementDay
 *
 * @phpstan-type WorkoutSummary array{link: ModuleLink, count: int, items: list<WorkoutSession>}
 * @phpstan-type NutritionSummary array{link: ModuleLink, totals: DiaryTotals, comparisons: array<string, Comparison>}
 * @phpstan-type MeasurementSummary array{link: ModuleLink, primary: array<string, string>, additional: int, units: string}
 * @phpstan-type GoalSummary array{link: ModuleLink, starts: list<string>, completions: list<string>}
 * @phpstan-type HabitRow array{id: int, name: string, state: string, checked: bool, timezone: string|null}
 * @phpstan-type HabitSummary array{link: ModuleLink, daily: list<HabitRow>, dailyDone: int, weekly: list<HabitRow>, other: list<HabitRow>}
 * @phpstan-type Activity array{
 *     workouts: WorkoutSummary|null, cardio: array{link: ModuleLink, units: string, preview: Preview}|null, nutrition: NutritionSummary|null,
 *     measurements: MeasurementSummary|null, goals: GoalSummary|null, recovery: RecoverySummary|null, habits: HabitSummary|null, supplements: SupplementDay|null
 * }
 */
final class DailyOverview
{
    private const PREVIEW_LIMIT = 3;

    /**
     * @param  array<string, Domain>  $domains  The visible and authorized navigation entries.
     * @return Activity
     */
    public function summarize(User $owner, array $domains, CarbonImmutable $day): array
    {
        $domain = $domains[FeatureRegistry::HEALTH_FITNESS] ?? null;
        $modules = ($domain['link'] ?? null) === null ? [] : array_column($domain['modules'], null, 'route');
        $workouts = $modules['fitness.workouts'] ?? null;
        $cardio = $modules['fitness.workouts.cardio'] ?? null;
        $diary = $modules['fitness.nutrition'] ?? null;
        $measurements = $modules['fitness.body-progress'] ?? null;
        $goals = $modules['fitness.goals'] ?? null;
        $gate = Gate::forUser($owner);
        $date = $day->toDateString();

        return [
            'workouts' => $workouts !== null && $gate->allows('viewAny', WorkoutSession::class) ? $this->workouts($owner, $workouts, $day) : null,
            'cardio' => $cardio !== null && $gate->allows('viewAny', CardioActivity::class)
                ? [
                    'link' => $cardio, 'units' => $owner->preferences->measurement_system,
                    'preview' => CardioAnalytics::preview($owner, MeasurementAnalytics::preset($day, 1), self::PREVIEW_LIMIT),
                ]
                : null,
            'recovery' => RecoveryDashboard::summarize($owner, $modules['fitness.recovery'] ?? null, $day),
            'supplements' => SupplementDashboard::day($owner, $modules['fitness.supplements'] ?? null, $day),
            'nutrition' => $diary !== null && $gate->allows('viewAny', FoodDiaryEntry::class)
                ? ['link' => $diary, ...NutritionTargetComparison::summaryOn($owner, $date)] : null,
            'measurements' => $measurements !== null && $gate->allows('viewAny', BodyMeasurement::class) ? $this->measurements($owner, $measurements, $date) : null,
            'goals' => $goals !== null && $gate->allows('viewAny', Goal::class) ? $this->goals($owner, $goals, $day) : null,
            'habits' => $this->habits($owner, $domains[FeatureRegistry::HABITS]['link'] ?? null, $day),
        ];
    }

    /**
     * @param  ModuleLink|null  $link
     * @return HabitSummary|null
     */
    private function habits(User $owner, ?array $link, CarbonImmutable $day): ?array
    {
        if ($link === null || Gate::forUser($owner)->denies('viewAny', Habit::class)) {
            return null;
        }

        $now = HabitCalendar::now();
        $date = MeasurementAnalytics::civilDate($day->toDateString());
        $period = ['start' => $date, 'end' => $date];
        $habits = $owner->habits()->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'timezone', 'status', 'created_at', 'archived_at']);
        HabitTimeline::load($habits, $period, $now);
        $summary = ['link' => $link, 'daily' => [], 'dailyDone' => 0, 'weekly' => [], 'other' => []];
        foreach ($habits as $habit) {
            $timeline = new HabitTimeline($habit, $now);
            if ($timeline->bounds($period) === null) {
                continue;
            }

            $activity = $timeline->day($date);
            $mode = $activity['window']?->mode;
            if ($mode === null && ! $activity['checked']) {
                continue;
            }

            $group = match ($mode) {
                null => 'other',
                'weekly_target' => 'weekly',
                default => 'daily',
            };
            $summary[$group][] = [
                'id' => $habit->id, 'name' => $habit->name, 'checked' => $activity['checked'],
                'state' => $group === 'weekly' && ! $activity['checked'] ? 'not_recorded' : $activity['state'],
                'timezone' => $habit->timezone === $owner->preferences->timezone ? null : $habit->timezone,
            ];
            if ($group === 'daily' && $activity['checked']) {
                $summary['dailyDone']++;
            }
        }

        return $summary;
    }

    /**
     * @param  ModuleLink  $link
     * @return WorkoutSummary
     */
    private function workouts(User $owner, array $link, CarbonImmutable $day): array
    {
        $query = WorkoutAnalytics::completedOn($owner, $day->toDateString());
        $count = (clone $query)->count();
        $items = $count === 0 ? [] : $query
            ->select(['id', 'user_id', 'name', 'started_at', 'completed_at'])
            ->withCount('exercises')->withWorkingSetCount()
            ->latest('completed_at')->latest('id')->limit(self::PREVIEW_LIMIT)->get()
            ->filter(fn (WorkoutSession $session): bool => Gate::forUser($owner)->allows('view', $session))->all();

        return ['link' => $link, 'count' => $count, 'items' => array_values($items)];
    }

    /**
     * @param  ModuleLink  $link
     * @return MeasurementSummary
     */
    private function measurements(User $owner, array $link, string $date): array
    {
        $fields = array_keys(BodyMeasurement::labels());
        $record = $owner->bodyMeasurements()->onDate($date)->first(['id', 'user_id', ...$fields]);
        $values = [];
        if ($record !== null && Gate::forUser($owner)->allows('view', $record)) {
            foreach ($fields as $field) {
                $value = $record->getAttribute($field);
                if (is_string($value)) {
                    $values[$field] = $value;
                }
            }
        }
        $primary = array_intersect_key($values, BodyMeasurement::GROUPS['primary']);

        return [
            'link' => $link, 'primary' => $primary, 'additional' => count($values) - count($primary),
            'units' => $owner->preferences->measurement_system,
        ];
    }

    /**
     * @param  ModuleLink  $link
     * @return GoalSummary
     */
    private function goals(User $owner, array $link, CarbonImmutable $day): array
    {
        $date = $day->toDateString();
        $timezone = $owner->preferences->timezone;
        $appTimezone = config('app.timezone');
        $start = CarbonImmutable::parse($date, $timezone)->setTimezone($appTimezone);
        $end = CarbonImmutable::parse($day->addDay()->toDateString(), $timezone)->setTimezone($appTimezone);

        $query = $owner->goals()->fitness()->limit(self::PREVIEW_LIMIT);
        $columns = ['id', 'title', 'domain_key', 'user_id'];
        $starts = (clone $query)->where('start_date', $date)->latest('id')->get($columns);
        $completions = $query->where('completed_at', '>=', $start)->where('completed_at', '<', $end)
            ->latest('completed_at')->latest('id')->get($columns);
        $canView = fn (Goal $goal): bool => Gate::forUser($owner)->allows('view', $goal);
        $title = fn (Goal $goal): string => $goal->title;

        return [
            'link' => $link,
            'starts' => array_values($starts->filter($canView)->map($title)->all()),
            'completions' => array_values($completions->filter($canView)->map($title)->all()),
        ];
    }
}
