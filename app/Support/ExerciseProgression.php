<?php

namespace App\Support;

use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Models\WorkoutSet;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use InvalidArgumentException;

/**
 * @phpstan-import-type Period from MeasurementAnalytics
 *
 * @phpstan-type Configuration array{equipment_type: string, tracking_mode: string, load_convention: ?string}
 * @phpstan-type Observation array{id: int, name: string, date: CarbonImmutable, value: string}
 */
final class ExerciseProgression
{
    public const PRESETS = [
        '30' => 'Last 30 days', '90' => 'Last 90 days', '365' => 'Last 365 days', 'custom' => 'Custom date range',
    ];

    public const PAGE_SIZE = 120;

    /** @return Collection<int, Exercise> */
    public static function exerciseOptions(User $owner, string $search, ?int $selected): Collection
    {
        $recorded = self::workingSets($owner)->select('entries.exercise_id');
        $pattern = WorkoutHistory::searchPattern($search);

        return Exercise::query()->referenceableBy($owner)
            ->where(fn (Builder $options) => $options->where(fn (Builder $matches) => $matches->whereIn('id', $recorded)
                ->where(fn (Builder $names) => $names->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("name_km LIKE ? ESCAPE '!'", [$pattern])))
                ->orWhereKey($selected ?? 0))
            ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$selected ?? 0])
            ->orderBy('name')->orderBy('id')->limit(WorkoutHistory::OPTION_LIMIT)
            ->get(['id', 'name', 'name_km', 'user_id', 'equipment_type']);
    }

    /** @return array<string, Configuration> */
    public static function configurations(User $owner, Exercise $exercise): array
    {
        $records = self::workingSets($owner)->where('entries.exercise_id', $exercise->id)
            ->whereIn('entries.equipment_type', array_keys(ExerciseClassification::EQUIPMENT))
            ->whereIn('entries.tracking_mode', array_keys(ExerciseClassification::TRACKING))
            ->where(fn (Builder $loads) => $loads->whereNull('entries.load_convention')
                ->orWhereIn('entries.load_convention', array_keys(ExerciseClassification::LOADS)))
            ->groupBy('entries.equipment_type', 'entries.tracking_mode', 'entries.load_convention')
            ->orderByRaw('MAX(workout_sessions.completed_at) DESC')
            ->orderBy('entries.equipment_type')->orderBy('entries.tracking_mode')->orderBy('entries.load_convention')
            ->get(['entries.equipment_type', 'entries.tracking_mode', 'entries.load_convention']);

        $configurations = [];
        foreach ($records as $record) {
            $equipment = (string) $record->getAttribute('equipment_type');
            $mode = (string) $record->getAttribute('tracking_mode');
            $convention = $record->getAttribute('load_convention');
            if (ExerciseClassification::acceptsLoad($mode, $convention)) {
                $configurations[implode('.', [$equipment, $mode, $convention ?? 'none'])] = [
                    'equipment_type' => $equipment, 'tracking_mode' => $mode, 'load_convention' => $convention,
                ];
            }
        }

        return $configurations;
    }

    /**
     * @param  Configuration  $configuration
     * @return array<string, string>
     */
    public static function metrics(array $configuration): array
    {
        $metrics = match ($configuration['tracking_mode']) {
            'weight_reps' => [
                'load' => $configuration['load_convention'] === 'assisted_weight' ? 'Lowest assistance' : 'Heaviest working-set load',
                'max_reps_at_load' => 'Most reps at selected load',
                'total_reps_at_load' => 'Total reps at selected load',
            ],
            'reps' => ['max_reps' => 'Most reps in one set', 'total_reps' => 'Total working reps'],
            'duration' => ['max_duration' => 'Longest working set', 'total_duration' => 'Total working duration'],
            default => throw new InvalidArgumentException('Unsupported progression tracking mode.'),
        };

        return [...$metrics, 'set_count' => 'Completed working sets'];
    }

    public static function needsExactLoad(string $metric): bool
    {
        return in_array($metric, ['max_reps_at_load', 'total_reps_at_load'], true);
    }

    /**
     * @param  Configuration  $configuration
     * @param  Period  $period
     * @return Builder<WorkoutSession>
     */
    public static function series(User $owner, Exercise $exercise, array $configuration, array $period, string $metric, ?string $exactLoad): Builder
    {
        if (! isset(self::metrics($configuration)[$metric]) || (self::needsExactLoad($metric) && $exactLoad === null)) {
            throw new InvalidArgumentException('Expected a supported progression metric with its required filters.');
        }

        $query = self::workouts($owner, $exercise, $configuration, $period);
        if (self::needsExactLoad($metric)) {
            $query->where('actuals.load_kg', $exactLoad);
        }

        [$aggregate, $column] = match ($metric) {
            'load' => [$configuration['load_convention'] === 'assisted_weight' ? 'MIN' : 'MAX', 'actuals.load_kg'],
            'max_reps', 'max_reps_at_load' => ['MAX', 'actuals.reps'],
            'total_reps', 'total_reps_at_load' => ['SUM', 'actuals.reps'],
            'max_duration' => ['MAX', 'actuals.duration_seconds'],
            'total_duration' => ['SUM', 'actuals.duration_seconds'],
            'set_count' => ['COUNT', '*'],
            default => throw new InvalidArgumentException('Unsupported progression metric.'),
        };
        if ($column !== '*') {
            $query->whereNotNull($column);
        }

        return $query->selectRaw("$aggregate($column) AS progression_value");
    }

    /**
     * @param  Builder<WorkoutSession>  $series
     * @return LengthAwarePaginator<int, Observation>
     */
    public static function observations(Builder $series): LengthAwarePaginator
    {
        return (clone $series)->latest('workout_sessions.workout_date')->latest('workout_sessions.completed_at')->latest('workout_sessions.id')
            ->paginate(self::PAGE_SIZE)->through(self::observation(...));
    }

    /**
     * @param  Builder<WorkoutSession>  $series
     * @return array{count: int, first: Observation, latest: Observation, change: ?BigDecimal, relative: ?BigDecimal}|null
     */
    public static function summary(Builder $series, int $count): ?array
    {
        if ($count === 0) {
            return null;
        }
        $firstWorkout = (clone $series)->oldest('workout_sessions.workout_date')->oldest('workout_sessions.completed_at')->oldest('workout_sessions.id')->first();
        $latestWorkout = $count === 1 ? $firstWorkout
            : (clone $series)->latest('workout_sessions.workout_date')->latest('workout_sessions.completed_at')->latest('workout_sessions.id')->first();
        if ($firstWorkout === null || $latestWorkout === null) {
            return null;
        }
        $first = self::observation($firstWorkout);
        $latest = self::observation($latestWorkout);
        $baseline = BigDecimal::of($first['value']);
        $change = $count > 1 ? BigDecimal::of($latest['value'])->minus($baseline) : null;
        $relative = $change !== null && $baseline->isPositive()
            ? $change->multipliedBy(100)->dividedBy($baseline, 2, RoundingMode::HalfUp) : null;

        return ['count' => $count, 'first' => $first, 'latest' => $latest, 'change' => $change, 'relative' => $relative];
    }

    /**
     * @param  Configuration  $configuration
     * @param  Period  $period
     * @return Collection<int, WorkoutSession>
     */
    public static function comparison(User $owner, Exercise $exercise, array $configuration, array $period): Collection
    {
        return self::workouts($owner, $exercise, $configuration, $period)
            ->latest('workout_sessions.workout_date')->latest('workout_sessions.completed_at')->latest('workout_sessions.id')
            ->limit(2)
            ->with(['exercises' => function ($entries) use ($exercise, $configuration): void {
                self::applyConfiguration($entries->getQuery(), $configuration, '');
                $entries->where('exercise_id', $exercise->id)->with(['sets' => fn ($sets) => $sets
                    ->where('status', 'completed')->where('set_type', 'working')]);
            }])->get();
    }

    /**
     * @return array{matched: list<array{latest: WorkoutSet, previous: WorkoutSet}>, latestOnly: list<WorkoutSet>, previousOnly: list<WorkoutSet>}|null
     */
    public static function matchSets(WorkoutSession $latest, WorkoutSession $previous): ?array
    {
        if ($latest->exercises->count() !== 1 || $previous->exercises->count() !== 1) {
            return null;
        }

        $latestSets = $latest->exercises->sole()->sets->keyBy('position');
        $previousSets = $previous->exercises->sole()->sets->keyBy('position');
        $matched = [];
        foreach ($latestSets as $position => $set) {
            $prior = $previousSets->get($position);
            if ($prior !== null) {
                $matched[] = ['latest' => $set, 'previous' => $prior];
            }
        }

        return [
            'matched' => $matched,
            'latestOnly' => array_values($latestSets->diffKeys($previousSets)->all()),
            'previousOnly' => array_values($previousSets->diffKeys($latestSets)->all()),
        ];
    }

    /** @return array<string, BigDecimal> */
    public static function setChanges(WorkoutSet $latest, WorkoutSet $previous): array
    {
        $changes = [];
        foreach (['load' => 'load_kg', 'reps' => 'reps', 'duration' => 'duration_seconds'] as $measure => $column) {
            $before = $previous->getAttribute($column);
            $after = $latest->getAttribute($column);
            if ($before !== null && $after !== null) {
                $changes[$measure] = BigDecimal::of($after)->minus($before);
            }
        }

        return $changes;
    }

    public static function unit(string $metric, string $units): string
    {
        return match ($metric) {
            'load' => FitnessMeasurementUnits::unit('weight', $units),
            'max_duration', 'total_duration', 'duration' => 's',
            'set_count' => 'sets',
            default => 'reps',
        };
    }

    public static function display(string $value, string $metric, string $units): string
    {
        return $metric === 'load'
            ? FitnessMeasurementUnits::forDisplay($value, 'weight', $units, WorkoutPrescription::LOAD_BOUNDS)
            : (string) BigDecimal::of($value)->strippedOfTrailingZeros();
    }

    public static function displayChange(BigDecimal $value, string $metric, string $units): string
    {
        $display = $metric === 'load' ? FitnessMeasurementUnits::displayCalculated($value, 'weight', $units)
            : (string) $value->strippedOfTrailingZeros();

        return ($value->isPositive() && $display !== '0' ? '+' : '').$display;
    }

    public static function setValue(WorkoutSet $set, string $units): string
    {
        if ($set->reps !== null || $set->duration_seconds !== null) {
            return WorkoutSetValues::displayResult($set, $units);
        }

        return $set->load_kg === null ? __('No recorded values')
            : self::display($set->load_kg, 'load', $units).' '.__(self::unit('load', $units));
    }

    /** @return Observation */
    private static function observation(WorkoutSession $workout): array
    {
        return [
            'id' => $workout->id, 'name' => $workout->name,
            'date' => MeasurementAnalytics::civilDate($workout->workout_date->toDateString()),
            'value' => (string) BigDecimal::of((string) $workout->getAttribute('progression_value'))->strippedOfTrailingZeros(),
        ];
    }

    /** @return Builder<WorkoutSession> */
    private static function workingSets(User $owner): Builder
    {
        return WorkoutSession::query()->where('workout_sessions.user_id', $owner->id)->where('workout_sessions.status', 'completed')
            ->join('workout_session_exercises as entries', 'entries.workout_session_id', '=', 'workout_sessions.id')
            ->join('workout_sets as actuals', 'actuals.workout_session_exercise_id', '=', 'entries.id')
            ->whereNotNull('entries.exercise_id')->where('actuals.status', 'completed')->where('actuals.set_type', 'working');
    }

    /**
     * @param  Configuration  $configuration
     * @param  Period  $period
     * @return Builder<WorkoutSession>
     */
    private static function workouts(User $owner, Exercise $exercise, array $configuration, array $period): Builder
    {
        $days = MeasurementAnalytics::days($period);
        if ($days < 1 || $days > MeasurementAnalytics::MAX_DAYS) {
            throw new InvalidArgumentException('Expected a bounded progression period.');
        }

        $columns = ['workout_sessions.id', 'workout_sessions.name', 'workout_sessions.workout_date', 'workout_sessions.completed_at'];
        $query = self::workingSets($owner)->where('entries.exercise_id', $exercise->id)
            ->whereDate('workout_sessions.workout_date', '>=', $period['start']->toDateString())
            ->whereDate('workout_sessions.workout_date', '<=', $period['end']->toDateString())
            ->select($columns)->groupBy(...$columns);
        self::applyConfiguration($query, $configuration, 'entries.');

        return $query;
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  Configuration  $configuration
     */
    private static function applyConfiguration(Builder $query, array $configuration, string $prefix): void
    {
        foreach ($configuration as $column => $value) {
            $query->where($prefix.$column, $value);
        }
    }
}
