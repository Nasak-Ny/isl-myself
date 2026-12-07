<?php

namespace App\Support;

use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutSession;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * @phpstan-import-type Period from MeasurementAnalytics
 * @phpstan-import-type Configuration from ExerciseProgression
 *
 * @phpstan-type Activity array{workouts: int, working: int, warmup: int, elapsed: int}
 * @phpstan-type Week array{monday: CarbonImmutable, start: CarbonImmutable, end: CarbonImmutable, partial: bool}
 * @phpstan-type Workload array{volume_cents: int, reps: int, seconds: int, sets: int}
 * @phpstan-type ActivityWeek array{monday: CarbonImmutable, start: CarbonImmutable, end: CarbonImmutable, partial: bool, workouts: int, working: int, warmup: int, elapsed: int}
 * @phpstan-type WorkloadWeek array{monday: CarbonImmutable, start: CarbonImmutable, end: CarbonImmutable, partial: bool, volume_cents: int, reps: int, seconds: int, sets: int}
 * @phpstan-type ActivitySummary array{workouts: int, working: int, warmup: int, elapsed: int, trainingDays: int, averageElapsed: ?int, workoutsPerWeek: BigDecimal, workingPerWorkout: ?BigDecimal}
 */
final class WorkoutAnalytics
{
    public const PRESETS = [
        '7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days',
        '365' => 'Last 365 days', 'custom' => 'Custom date range',
    ];

    public const VOLUME_LABELS = [
        'total_weight' => 'Total recorded load-volume',
        'per_side' => 'Per-side recorded load-volume',
        'per_dumbbell' => 'Per-dumbbell recorded load-volume',
        'machine_indicated' => 'Indicated resistance-volume',
        'added_weight' => 'Added external load-volume',
    ];

    private const DATE = 'DATE(workout_sessions.workout_date)';

    private const EMPTY_ACTIVITY = ['workouts' => 0, 'working' => 0, 'warmup' => 0, 'elapsed' => 0];

    private const EMPTY_WORKLOAD = ['volume_cents' => 0, 'reps' => 0, 'seconds' => 0, 'sets' => 0];

    /** @param Period $period */
    public static function completedCount(User $owner, array $period): int
    {
        return self::inPeriod(self::completedSessions($owner), $period)->count();
    }

    /** @return Builder<WorkoutSession> */
    public static function completedOn(User $owner, string $date): Builder
    {
        return self::completedSessions($owner)->whereDate('workout_sessions.workout_date', $date);
    }

    /**
     * @param  Period  $period
     * @return array{
     *     days: array<string, Activity>,
     *     weeks: array<string, ActivityWeek>,
     *     summary: ActivitySummary
     * }
     */
    public static function activity(User $owner, array $period): array
    {
        $sessions = self::inPeriod(self::completedSessions($owner), $period);
        $date = self::DATE;
        $elapsed = match ($sessions->getModel()->getConnection()->getDriverName()) {
            'sqlite' => "CAST(strftime('%s', completed_at) AS INTEGER) - CAST(strftime('%s', started_at) AS INTEGER)",
            default => 'TIMESTAMPDIFF(SECOND, started_at, completed_at)',
        };
        $workouts = (clone $sessions)
            ->selectRaw("$date AS civil_date, COUNT(*) AS workouts, SUM(CASE WHEN completed_at > started_at THEN $elapsed ELSE 0 END) AS elapsed")
            ->groupByRaw($date)->get()->keyBy('civil_date');
        $sets = $sessions->join('workout_session_exercises as entries', 'entries.workout_session_id', '=', 'workout_sessions.id')
            ->join('workout_sets as actuals', 'actuals.workout_session_exercise_id', '=', 'entries.id')
            ->where('actuals.status', 'completed')
            ->selectRaw("$date AS civil_date, SUM(CASE WHEN actuals.set_type = 'working' THEN 1 ELSE 0 END) AS working,
                SUM(CASE WHEN actuals.set_type = 'warmup' THEN 1 ELSE 0 END) AS warmup")
            ->groupByRaw($date)->get()->keyBy('civil_date');

        $daily = [];
        $summary = self::EMPTY_ACTIVITY;
        $trainingDays = 0;
        foreach ($workouts as $day => $workout) {
            $daySets = $sets->get($day);
            $daily[(string) $day] = [
                'workouts' => (int) $workout->getAttribute('workouts'), 'elapsed' => (int) $workout->getAttribute('elapsed'),
                'working' => (int) $daySets?->getAttribute('working'), 'warmup' => (int) $daySets?->getAttribute('warmup'),
            ];
            foreach ($daily[$day] as $metric => $value) {
                $summary[$metric] += $value;
            }
            $trainingDays++;
        }

        $weekly = [];
        foreach ($daily as $day => $metrics) {
            $week = self::monday($day);
            $totals = $weekly[$week] ?? self::EMPTY_ACTIVITY;
            foreach ($metrics as $metric => $value) {
                $totals[$metric] += $value;
            }
            $weekly[$week] = $totals;
        }
        $weeks = [];
        foreach (self::weeks($period) as $key => $week) {
            $weeks[$key] = $week + ($weekly[$key] ?? self::EMPTY_ACTIVITY);
        }
        $count = $summary['workouts'];

        return [
            'days' => $daily, 'weeks' => $weeks, 'summary' => $summary + [
                'trainingDays' => $trainingDays,
                'averageElapsed' => $count === 0 ? null : (int) round($summary['elapsed'] / $count),
                'workoutsPerWeek' => BigDecimal::of($count)->multipliedBy(7)
                    ->dividedBy(MeasurementAnalytics::days($period), 2, RoundingMode::HalfUp),
                'workingPerWorkout' => $count === 0 ? null : BigDecimal::of($summary['working'])
                    ->dividedBy($count, 2, RoundingMode::HalfUp),
            ],
        ];
    }

    /**
     * @param  Period  $period
     * @return array<string, Week>
     */
    public static function weeks(array $period): array
    {
        self::ensureBounded($period);
        $weeks = [];
        for ($monday = $period['start']->startOfWeek(CarbonInterface::MONDAY); $monday <= $period['end']; $monday = $monday->addWeek()) {
            $sunday = $monday->addDays(6);
            $weeks[$monday->toDateString()] = [
                'monday' => $monday, 'start' => max($monday, $period['start']), 'end' => min($sunday, $period['end']),
                'partial' => $monday < $period['start'] || $sunday > $period['end'],
            ];
        }

        return $weeks;
    }

    /**
     * @param  Period  $period
     * @return array<string, CarbonImmutable>
     */
    public static function months(array $period): array
    {
        self::ensureBounded($period);
        $months = [];
        for ($month = $period['start']->startOfMonth(); $month <= $period['end']; $month = $month->addMonth()) {
            $months[$month->format('Y-m')] = $month;
        }

        return $months;
    }

    /**
     * @param  Period  $period
     * @return Period
     */
    public static function preceding(array $period): array
    {
        self::ensureBounded($period);

        return MeasurementAnalytics::preset($period['start']->subDay(), MeasurementAnalytics::days($period));
    }

    /** @return array{difference: BigDecimal, percent: ?BigDecimal} */
    public static function change(int|BigDecimal $current, int|BigDecimal $previous): array
    {
        $baseline = BigDecimal::of($previous);
        $difference = BigDecimal::of($current)->minus($baseline);

        return [
            'difference' => $difference,
            'percent' => $baseline->isPositive() ? $difference->multipliedBy(100)->dividedBy($baseline, 2, RoundingMode::HalfUp) : null,
        ];
    }

    /**
     * @param  Period  $period
     * @return LengthAwarePaginator<int, Exercise>
     */
    public static function exerciseFrequency(User $owner, array $period): LengthAwarePaginator
    {
        $counts = self::inPeriod(ExerciseProgression::workingSets($owner), $period)
            ->selectRaw('entries.exercise_id, COUNT(DISTINCT workout_sessions.id) AS workouts, COUNT(*) AS working_sets')
            ->groupBy('entries.exercise_id');

        return Exercise::query()->referenceableBy($owner)
            ->joinSub($counts, 'frequency', 'frequency.exercise_id', '=', 'exercises.id')
            ->orderByDesc('frequency.workouts')->orderByDesc('frequency.working_sets')->orderBy('exercises.name')->orderBy('exercises.id')
            ->paginate(10, ['exercises.id', 'exercises.user_id', 'exercises.name', 'exercises.name_km', 'frequency.workouts', 'frequency.working_sets'], 'exercisePage');
    }

    /** @param Configuration $configuration */
    public static function workloadMetric(array $configuration): ?string
    {
        return match ($configuration['tracking_mode']) {
            'weight_reps' => isset(self::VOLUME_LABELS[$configuration['load_convention']]) ? 'volume_cents' : null,
            'reps' => 'reps',
            'duration' => 'seconds',
            default => null,
        };
    }

    /**
     * @param  Configuration  $configuration
     * @param  Period  $period
     * @return array{summary: Workload, weeks: array<string, WorkloadWeek>}
     */
    public static function workload(User $owner, Exercise $exercise, array $configuration, array $period): array
    {
        $date = self::DATE;
        $records = self::workloadQuery($owner, $exercise, $configuration, $period)
            ->selectRaw("$date AS civil_date")->groupByRaw($date)->get();
        $summary = self::EMPTY_WORKLOAD;
        $weekly = [];
        foreach ($records as $record) {
            $week = self::monday((string) $record->getAttribute('civil_date'));
            $totals = $weekly[$week] ?? self::EMPTY_WORKLOAD;
            foreach (array_keys(self::EMPTY_WORKLOAD) as $metric) {
                $recorded = (int) $record->getAttribute($metric);
                $summary[$metric] += $recorded;
                $totals[$metric] += $recorded;
            }
            $weekly[$week] = $totals;
        }
        $weeks = [];
        foreach (self::weeks($period) as $key => $week) {
            $weeks[$key] = $week + ($weekly[$key] ?? self::EMPTY_WORKLOAD);
        }

        return ['summary' => $summary, 'weeks' => $weeks];
    }

    /**
     * @param  Configuration  $configuration
     * @param  Period  $period
     * @return LengthAwarePaginator<int, WorkoutSession>
     */
    public static function workloadWorkouts(User $owner, Exercise $exercise, array $configuration, array $period): LengthAwarePaginator
    {
        $columns = ['workout_sessions.id', 'workout_sessions.name', 'workout_sessions.workout_date', 'workout_sessions.completed_at'];

        return self::workloadQuery($owner, $exercise, $configuration, $period)
            ->addSelect($columns)->groupBy(...$columns)->orderByRaw(self::DATE.' DESC')
            ->latest('workout_sessions.completed_at')->latest('workout_sessions.id')->paginate(10, pageName: 'volumePage');
    }

    public static function volume(int $hundredths): BigDecimal
    {
        return BigDecimal::of($hundredths)->withPointMovedLeft(2);
    }

    /**
     * @param  Configuration  $configuration
     * @param  Period  $period
     * @return Builder<WorkoutSession>
     */
    private static function workloadQuery(User $owner, Exercise $exercise, array $configuration, array $period): Builder
    {
        $metric = self::workloadMetric($configuration);
        if ($metric === null) {
            throw new InvalidArgumentException('Expected a supported recording configuration.');
        }
        $query = self::inPeriod(ExerciseProgression::workingSets($owner)->where('entries.exercise_id', $exercise->id), $period);
        ExerciseProgression::applyConfiguration($query, $configuration, 'entries.');

        $volume = '0';
        if ($metric === 'volume_cents') {
            $query->whereBetween('actuals.load_kg', WorkoutPrescription::LOAD_BOUNDS);
            $integer = $query->getModel()->getConnection()->getDriverName() === 'sqlite' ? 'INTEGER' : 'SIGNED';
            $volume = "SUM(CAST(ROUND(actuals.load_kg * 100, 0) AS $integer) * actuals.reps)";
        }
        if ($metric === 'seconds') {
            $query->whereBetween('actuals.duration_seconds', [1, WorkoutSetValues::MAX_DURATION_SECONDS]);
        } else {
            $query->whereBetween('actuals.reps', [1, WorkoutSetValues::MAX_REPS]);
        }
        $seconds = $metric === 'seconds' ? 'SUM(actuals.duration_seconds)' : '0';
        $reps = $metric === 'seconds' ? '0' : 'SUM(actuals.reps)';

        return $query->selectRaw("$volume AS volume_cents, $seconds AS seconds, $reps AS reps, COUNT(*) AS sets");
    }

    /** @return Builder<WorkoutSession> */
    private static function completedSessions(User $owner): Builder
    {
        return WorkoutSession::query()->where('workout_sessions.user_id', $owner->id)
            ->where('workout_sessions.status', 'completed');
    }

    /**
     * @param  Builder<WorkoutSession>  $query
     * @param  Period  $period
     * @return Builder<WorkoutSession>
     */
    private static function inPeriod(Builder $query, array $period): Builder
    {
        self::ensureBounded($period);

        return $query->whereBetween(DB::raw(self::DATE), [$period['start']->toDateString(), $period['end']->toDateString()]);
    }

    /** @param Period $period */
    private static function ensureBounded(array $period): void
    {
        if ($period['start'] > $period['end'] || MeasurementAnalytics::days($period) > MeasurementAnalytics::MAX_DAYS) {
            throw new InvalidArgumentException('Expected an inclusive period of up to 366 days.');
        }
    }

    private static function monday(string $day): string
    {
        return MeasurementAnalytics::civilDate($day)->startOfWeek(CarbonInterface::MONDAY)->toDateString();
    }
}
