<?php

namespace App\Support;

use App\Models\BodyMeasurement;
use App\Models\FitnessGoalTarget;
use App\Models\Goal;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-import-type Reading from MeasurementAnalytics
 * @phpstan-import-type Period from MeasurementAnalytics
 *
 * @phpstan-type Evaluation array{state: string, satisfied: bool, remaining: BigDecimal, progress: ?BigDecimal}
 * @phpstan-type Current array{first: Reading, latest: Reading, evaluation: Evaluation}
 * @phpstan-type Segment array{start: CarbonImmutable, end: CarbonImmutable, target: FitnessGoalTarget}
 * @phpstan-type HistoricalReading array{date: CarbonImmutable, value: string, target: ?FitnessGoalTarget, evaluation: ?Evaluation}
 */
final class FitnessGoalProgress
{
    public const FIELDS = ['body_weight' => 'weight_kg', 'waist_circumference' => 'waist_cm'];

    /** @return Evaluation */
    public static function evaluate(FitnessGoalTarget $target, string $value, ?string $baseline = null): array
    {
        $current = BigDecimal::of($value);
        $lower = BigDecimal::of($target->target_value);

        if ($target->comparison === 'range') {
            $upper = BigDecimal::of($target->target_upper_value ?? $target->target_value);
            $below = $current->isLessThan($lower);
            $above = $current->isGreaterThan($upper);

            return [
                'state' => $below ? 'below' : ($above ? 'above' : 'within'),
                'satisfied' => ! $below && ! $above,
                'remaining' => $below ? $lower->minus($current) : BigDecimal::max(BigDecimal::zero(), $current->minus($upper)),
                'progress' => null,
            ];
        }

        $increasing = $target->comparison === 'at_least';
        $distance = $increasing ? $lower->minus($current) : $current->minus($lower);
        $satisfied = ! $distance->isPositive();
        $progress = null;

        if ($baseline !== null) {
            $initial = BigDecimal::of($baseline);
            $required = $increasing ? $lower->minus($initial) : $initial->minus($lower);
            if ($required->isPositive()) {
                $change = $increasing ? $current->minus($initial) : $initial->minus($current);
                $proportion = BigDecimal::max(BigDecimal::zero(), BigDecimal::min($required, $change));
                $progress = $proportion->multipliedBy(100)->dividedBy($required, 1, RoundingMode::HalfUp);
            }
        }

        return [
            'state' => $satisfied ? 'reached' : 'unreached',
            'satisfied' => $satisfied,
            'remaining' => BigDecimal::max(BigDecimal::zero(), $distance),
            'progress' => $progress,
        ];
    }

    public static function label(string $state, bool $current = true): string
    {
        return match ($state) {
            'below' => __('Below range'),
            'above' => __('Above range'),
            'within' => __('Within range'),
            'reached' => $current ? __('Target reached on latest reading') : __('Target met'),
            default => $current ? __('Not yet reached') : __('Target not met'),
        };
    }

    /**
     * @param  iterable<Goal>  $goals  A bounded page with effectiveTarget eager loaded.
     * @return array<int, Current>
     */
    public static function currentFor(User $user, iterable $goals, string $today): array
    {
        $dateQueries = [];
        $eligible = [];
        foreach ($goals as $goal) {
            $field = self::FIELDS[$goal->kind] ?? null;
            if ($goal->user_id !== $user->id || $field === null || $goal->start_date->toDateString() > $today || $goal->effectiveTarget === null) {
                continue;
            }

            $target = $goal->effectiveTarget;
            $start = max($goal->start_date->toDateString(), $target->effective_from->toDateString());
            $query = $user->bodyMeasurements()->select('measurement_date')->whereNotNull($field)
                ->whereBetween('measurement_date', [$start, $today])->limit(1);
            $dateQueries['first_'.$goal->id] = (clone $query)->orderBy('measurement_date');
            $dateQueries['latest_'.$goal->id] = $query->recent();
            $eligible[$goal->id] = [$target, $field];
        }

        if ($eligible === []) {
            return [];
        }

        $dates = (array) DB::query()->select($dateQueries)->first();
        $records = $user->bodyMeasurements()->whereIn('measurement_date', array_unique(array_filter($dates)))
            ->get(['measurement_date', ...array_values(self::FIELDS)])
            ->keyBy(fn (BodyMeasurement $record): string => $record->measurement_date->toDateString());

        $results = [];
        foreach ($eligible as $id => [$target, $field]) {
            $firstDate = $dates['first_'.$id] ?? null;
            $latestDate = $dates['latest_'.$id] ?? null;
            if (! is_string($firstDate) || ! is_string($latestDate)) {
                continue;
            }

            $first = $records->get($firstDate);
            $latest = $records->get($latestDate);
            $firstValue = $first?->getAttribute($field);
            $latestValue = $latest?->getAttribute($field);
            if ($first !== null && is_string($firstValue) && $latest !== null && is_string($latestValue)) {
                $results[$id] = [
                    'first' => ['date' => $first->measurement_date, 'value' => $firstValue],
                    'latest' => ['date' => $latest->measurement_date, 'value' => $latestValue],
                    'evaluation' => self::evaluate($target, $latestValue, $first->measurement_date->eq($latest->measurement_date) ? null : $firstValue),
                ];
            }
        }

        return $results;
    }

    /**
     * @param  Period  $period
     * @param  list<Reading>  $readings
     * @return array{segments: list<Segment>, readings: list<HistoricalReading>}
     */
    public static function history(Goal $goal, array $period, array $readings): array
    {
        $start = max($period['start'], MeasurementAnalytics::civilDate($goal->start_date->toDateString()));
        $end = $period['end'];
        $segments = $start <= $end ? self::segments($goal, $start, $end) : [];
        $index = 0;
        $evaluated = [];

        foreach ($readings as $reading) {
            while (isset($segments[$index]) && $segments[$index]['end'] < $reading['date']) {
                $index++;
            }

            $segment = $segments[$index] ?? null;
            $target = $segment !== null && $segment['start'] <= $reading['date'] ? $segment['target'] : null;
            $evaluated[] = [
                ...$reading,
                'target' => $target,
                'evaluation' => $target === null ? null : self::evaluate($target, $reading['value']),
            ];
        }

        return ['segments' => $segments, 'readings' => $evaluated];
    }

    /** @return list<Segment> */
    private static function segments(Goal $goal, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $initial = $goal->targetOn($start->toDateString());
        $dailyIds = $goal->targets()->where('effective_from', '>', $start->toDateString())
            ->where('effective_from', '<=', $end->toDateString())
            ->selectRaw('MAX(id)')->groupBy('effective_from');
        $targets = FitnessGoalTarget::query()->whereIn('id', $dailyIds->getQuery())
            ->orderBy('effective_from')->get()->all();
        if ($initial !== null) {
            array_unshift($targets, $initial);
        }

        $segments = [];
        foreach ($targets as $index => $target) {
            $effective = MeasurementAnalytics::civilDate($target->effective_from->toDateString());
            $next = $targets[$index + 1] ?? null;
            $segments[] = [
                'start' => max($start, $effective),
                'end' => $next === null ? $end : MeasurementAnalytics::civilDate($next->effective_from->toDateString())->subDay(),
                'target' => $target,
            ];
        }

        return $segments;
    }
}
