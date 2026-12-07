<?php

namespace App\Support;

use App\Models\BodyMeasurement;
use App\Models\FitnessPhase;
use App\Models\FoodDiaryEntry;
use App\Models\Goal;
use App\Models\NutritionTarget;
use App\Models\User;
use App\Models\WorkoutSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

/**
 * @phpstan-import-type Domain from WorkspaceNavigation
 * @phpstan-import-type ModuleLink from WorkspaceNavigation
 * @phpstan-import-type Current from FitnessGoalProgress
 * @phpstan-import-type Period from MeasurementAnalytics
 * @phpstan-import-type Reading from MeasurementAnalytics
 * @phpstan-import-type Statistics from MeasurementAnalytics
 * @phpstan-import-type ActivitySummary from WorkoutAnalytics
 * @phpstan-import-type ActivityWeek from WorkoutAnalytics
 * @phpstan-import-type Summary from FoodDiaryTotals as DiaryTotals
 * @phpstan-import-type Comparison from NutritionTargetComparison
 * @phpstan-import-type SummaryReport from NutritionAnalytics
 *
 * @phpstan-type GoalSummary array{link: ModuleLink, count: int, items: list<Goal>, progress: array<int, Current>}
 * @phpstan-type RecentRecord array{date: CarbonImmutable, primary: array<string, string>, additional: int}
 * @phpstan-type MeasurementSummary array{
 *     link: ModuleLink, latest: array<string, Reading|null>, recent: list<RecentRecord>,
 *     latestDate: ?CarbonImmutable, period: ?Period, trends: array<string, Statistics|null>
 * }
 * @phpstan-type WorkoutSummary array{
 *     link: ModuleLink, active: ?WorkoutSession, canStart: bool, recent: list<WorkoutSession>,
 *     period: Period, count: int, statistics: ?ActivitySummary, weeks: array<string, ActivityWeek>
 * }
 * @phpstan-type NutritionSummary array{
 *     link: ModuleLink, date: CarbonImmutable, totals: DiaryTotals, comparisons: array<string, Comparison>,
 *     canLog: bool, week: SummaryReport|null
 * }
 * @phpstan-type Summary array{
 *     profile: array{link: ModuleLink, hasDetails: bool}|null, goals: GoalSummary|null,
 *     phase: array{link: ModuleLink, current: ?FitnessPhase, elapsedDays: ?int}|null,
 *     measurements: MeasurementSummary|null, exerciseLibrary: ModuleLink|null, workoutPrograms: ModuleLink|null,
 *     workouts: WorkoutSummary|null, foodLibrary: ModuleLink|null, foodDiary: NutritionSummary|null, units: string,
 *     shortcuts: array{log: bool, createGoal: bool, startPhase: bool}
 * }
 */
final class FitnessDashboard
{
    private const SUMMARY_LIMIT = 3;

    /**
     * @param  Domain|null  $domain  The visible and authorized navigation entry.
     * @return Summary|null
     */
    public function summarize(User $user, ?array $domain, ?CarbonImmutable $localDate = null, bool $workspace = false): ?array
    {
        if ($domain === null || $domain['link'] === null) {
            return null;
        }

        $modules = array_column($domain['modules'], null, 'route');
        $profileLink = $modules['fitness.profile'] ?? null;
        $goalsLink = $modules['fitness.goals'] ?? null;
        $phaseLink = $modules['fitness.phases'] ?? null;
        $bodyLink = $modules['fitness.body-progress'] ?? null;
        $workoutsLink = $modules['fitness.workouts'] ?? null;
        $diaryLink = $modules['fitness.nutrition'] ?? null;
        $localDate ??= $user->preferences->localDate();
        $today = $localDate->toDateString();
        $phase = $phaseLink === null ? null : $user->fitnessPhases()->active()
            ->first(['title', 'type', 'start_date', 'end_date']);
        $gate = Gate::forUser($user);

        return [
            'profile' => $profileLink === null ? null : ['link' => $profileLink, 'hasDetails' => $user->fitnessProfile?->hasDetails() === true],
            'goals' => $goalsLink === null ? null : $this->goals($user, $goalsLink, $today, $bodyLink !== null),
            'phase' => $phaseLink === null ? null : ['link' => $phaseLink, 'current' => $phase, 'elapsedDays' => $phase?->calendarDays($today)],
            'measurements' => $bodyLink === null ? null : $this->measurements($user, $bodyLink, $localDate, $workspace),
            'exerciseLibrary' => $modules['fitness.exercises'] ?? null,
            'workoutPrograms' => $modules['fitness.programs'] ?? null,
            'foodLibrary' => $modules['fitness.foods'] ?? null,
            'foodDiary' => $diaryLink !== null && $gate->allows('viewAny', FoodDiaryEntry::class)
                ? $this->nutrition($user, $diaryLink, $localDate, $workspace)
                : null,
            'workouts' => $workoutsLink !== null && $gate->allows('viewAny', WorkoutSession::class)
                ? $this->workouts($user, $workoutsLink, $localDate, $workspace)
                : null,
            'units' => $user->preferences->measurement_system,
            'shortcuts' => [
                'log' => ! $workspace && $bodyLink !== null && $gate->allows('create', BodyMeasurement::class),
                'createGoal' => ! $workspace && $goalsLink !== null && $gate->allows('create', Goal::class),
                'startPhase' => ! $workspace && $phaseLink !== null && $phase === null && $gate->allows('create', FitnessPhase::class),
            ],
        ];
    }

    /**
     * @param  ModuleLink  $link
     * @return NutritionSummary
     */
    private function nutrition(User $user, array $link, CarbonImmutable $localDate, bool $workspace): array
    {
        $today = $localDate->toDateString();
        $gate = Gate::forUser($user);
        $showTargets = $gate->allows('viewAny', NutritionTarget::class);
        $week = $workspace ? NutritionAnalytics::summarize($user, MeasurementAnalytics::preset($localDate, 7), $showTargets) : null;

        if ($week !== null) {
            $day = $week['days'][$today];
            $totals = $day['totals'];
            $comparisons = NutritionTargetComparison::forValues($totals, $day['targets']);
        } else {
            $totals = FoodDiaryTotals::forDates($user->foodDiaryEntries()->getQuery()->where('diary_date', $today))[$today]
                ?? FoodDiaryTotals::emptySummary();
            $target = $showTargets ? $user->nutritionTargets()->getQuery()->effectiveOn($today)->first(array_keys(FoodCatalog::NUTRIENTS)) : null;
            $comparisons = NutritionTargetComparison::forDay($totals, $target);
        }

        return [
            'link' => $link, 'date' => $localDate, 'totals' => $totals, 'comparisons' => $comparisons,
            'canLog' => $gate->allows('create', FoodDiaryEntry::class), 'week' => $week,
        ];
    }

    /**
     * @param  ModuleLink  $link
     * @return WorkoutSummary
     */
    private function workouts(User $user, array $link, CarbonImmutable $localDate, bool $workspace): array
    {
        $period = MeasurementAnalytics::preset($localDate, $workspace ? 30 : 7);
        $activity = $workspace ? WorkoutAnalytics::activity($user, $period) : null;
        $active = $user->workoutSessions()->where('active_slot', 1)
            ->select(['id', 'user_id', 'status', 'name', 'workout_date'])
            ->withCount([
                'sets as completed_sets' => fn ($sets) => $sets->where('workout_sets.status', 'completed'),
                'sets as pending_sets' => fn ($sets) => $sets->where('workout_sets.status', 'pending'),
                'sets as skipped_sets' => fn ($sets) => $sets->where('workout_sets.status', 'skipped'),
            ])->first();
        $recent = $user->workoutSessions()->where('status', 'completed')
            ->select(['id', 'name', 'workout_date', 'started_at', 'completed_at'])
            ->withCount(['sets as working_sets' => fn ($sets) => $sets->where('workout_sets.status', 'completed')
                ->where('workout_sets.set_type', 'working')])
            ->latest('workout_date')->latest('completed_at')->latest('id')
            ->limit($workspace ? self::SUMMARY_LIMIT : 1)->get();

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

    /**
     * @param  ModuleLink  $link
     * @return GoalSummary
     */
    private function goals(User $user, array $link, string $today, bool $showProgress): array
    {
        $active = $user->goals()->fitness()->where('status', 'active');
        $count = $active->count();
        $query = $active->select(['goals.id', 'goals.user_id', 'goals.title', 'goals.kind', 'goals.status', 'goals.start_date'])
            ->latest('goals.id')->limit(self::SUMMARY_LIMIT);
        if ($showProgress) {
            $query->withTargetOn($today);
        }
        $items = $count === 0 ? [] : array_values($query->get()->all());

        return [
            'link' => $link, 'count' => $count, 'items' => $items,
            'progress' => $showProgress ? FitnessGoalProgress::currentFor($user, $items, $today) : [],
        ];
    }

    /**
     * @param  ModuleLink  $link
     * @return MeasurementSummary
     */
    private function measurements(User $user, array $link, CarbonImmutable $localDate, bool $workspace): array
    {
        $fields = $workspace ? BodyMeasurement::SUMMARY_FIELDS : array_keys(BodyMeasurement::GROUPS['primary']);
        $latest = BodyMeasurement::latestValuesFor($user, $fields);
        $period = $workspace ? MeasurementAnalytics::preset($localDate, 30) : null;
        $trends = [];
        $recent = [];

        if ($period !== null) {
            foreach (MeasurementAnalytics::readingsForFields($user, $fields, $period) as $field => $readings) {
                $trends[$field] = MeasurementAnalytics::statistics($readings, $field);
            }
            $latestDate = $user->bodyMeasurements()->recent()->first(['measurement_date'])?->measurement_date;
        } else {
            $recent = $this->recent($user);
            $latestDate = $recent[0]['date'] ?? null;
        }

        return [
            'link' => $link, 'latest' => $latest, 'latestDate' => $latestDate,
            'recent' => $recent, 'period' => $period, 'trends' => $trends,
        ];
    }

    /** @return list<RecentRecord> */
    private function recent(User $user): array
    {
        $fields = array_keys(BodyMeasurement::labels());
        $primaryFields = BodyMeasurement::GROUPS['primary'];
        $records = $user->bodyMeasurements()->recent()
            ->limit(self::SUMMARY_LIMIT)->get(['measurement_date', ...$fields]);
        $recent = [];

        foreach ($records as $record) {
            $values = [];
            foreach ($fields as $field) {
                $value = $record->getAttribute($field);
                if (is_string($value)) {
                    $values[$field] = $value;
                }
            }
            $primary = array_intersect_key($values, $primaryFields);
            $recent[] = [
                'date' => $record->measurement_date, 'primary' => $primary,
                'additional' => count($values) - count($primary),
            ];
        }

        return $recent;
    }
}
