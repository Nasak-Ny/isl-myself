<?php

namespace App\Support;

use App\Models\FoodDiaryEntry;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * @phpstan-import-type Period from MeasurementAnalytics
 * @phpstan-import-type Summary from FoodDiaryTotals
 *
 * @phpstan-type Day array{date: CarbonImmutable, totals: Summary, targets: array<string, string>}
 * @phpstan-type Intake array{average: ?BigRational, days: int, estimated: bool}
 * @phpstan-type Matched array{days: int, logged: ?BigRational, target: ?BigRational, percent: ?BigRational, estimated: bool}
 * @phpstan-type Coverage array{calendar: int, logged: int, missing: int, percent: BigRational}
 * @phpstan-type SummaryReport array{period: Period, days: array<string, Day>, coverage: Coverage, averages: array<string, Intake>}
 * @phpstan-type Change array{amount: ?BigRational, relative: ?BigRational}
 * @phpstan-type Row array{start: CarbonImmutable, end: CarbonImmutable, partial: bool, loggedDays: int,
 *     intake: Intake, incompleteDays: int, subtotal: ?string, estimated: bool, applicableTarget: ?string, matched: Matched}
 * @phpstan-type Report array{days: array<string, Day>, previousPeriod: Period, coverage: Coverage, previousCoverage: Coverage,
 *     coverageChange: Change, averages: array<string, array{current: Intake, previous: Intake, change: Change}>,
 *     targets: array<string, Matched>}
 */
final class NutritionAnalytics
{
    public const DAILY_CHART_DAYS = 30;

    /**
     * @param  Period  $period
     * @return Report
     */
    public static function report(User $owner, array $period): array
    {
        self::validatePeriod($period, $owner->preferences->localDate()->toDateString());

        $previous = WorkoutAnalytics::preceding($period);
        $start = $period['start']->toDateString();
        $end = $period['end']->toDateString();
        $totals = FoodDiaryTotals::forDates($owner->foodDiaryEntries()->getQuery()->whereBetween('diary_date', [
            max(FoodDiaryEntry::EARLIEST_DATE, $previous['start']->toDateString()), $end,
        ]));
        $currentTotals = array_filter($totals, fn (string $date): bool => $date >= $start, ARRAY_FILTER_USE_KEY);
        $previousTotals = array_diff_key($totals, $currentTotals);
        $days = self::days($owner, $period, $currentTotals);

        $coverage = self::coverage(MeasurementAnalytics::days($period), count($currentTotals));
        $previousCoverage = self::coverage(MeasurementAnalytics::days($previous), count($previousTotals));
        $averages = $targets = [];
        foreach (array_keys(FoodCatalog::NUTRIENTS) as $field) {
            $current = self::intake($currentTotals, $field);
            $prior = self::intake($previousTotals, $field);
            $averages[$field] = ['current' => $current, 'previous' => $prior, 'change' => self::change($current['average'], $prior['average'])];
            $targets[$field] = self::matched($days, $field);
        }

        return [
            'days' => $days, 'previousPeriod' => $previous, 'coverage' => $coverage, 'previousCoverage' => $previousCoverage,
            'coverageChange' => self::change($coverage['percent'], $previousCoverage['percent']), 'averages' => $averages, 'targets' => $targets,
        ];
    }

    /**
     * @param  Period  $period
     * @return SummaryReport
     */
    public static function summarize(User $owner, array $period, bool $includeTargets): array
    {
        self::validatePeriod($period, $owner->preferences->localDate()->toDateString());
        $totals = FoodDiaryTotals::forDates($owner->foodDiaryEntries()->getQuery()->whereBetween('diary_date', [
            $period['start']->toDateString(), $period['end']->toDateString(),
        ]));
        $averages = [];
        foreach (array_keys(FoodCatalog::NUTRIENTS) as $field) {
            $averages[$field] = self::intake($totals, $field);
        }

        return [
            'period' => $period, 'days' => self::days($owner, $period, $totals, $includeTargets),
            'coverage' => self::coverage(MeasurementAnalytics::days($period), count($totals)), 'averages' => $averages,
        ];
    }

    /** @param  Period  $period */
    private static function validatePeriod(array $period, string $today): void
    {
        if ($period['start'] > $period['end'] || MeasurementAnalytics::days($period) > MeasurementAnalytics::MAX_DAYS
            || $period['start']->toDateString() < FoodDiaryEntry::EARLIEST_DATE || $period['end']->toDateString() > $today) {
            throw new InvalidArgumentException('Expected a valid nutrition period of up to 366 days ending by local today.');
        }
    }

    /**
     * @param  Period  $period
     * @param  array<string, Day>  $days
     * @return list<Row>
     */
    public static function trend(array $period, array $days, string $field): array
    {
        if (! isset(FoodCatalog::NUTRIENTS[$field])) {
            throw new InvalidArgumentException('Expected a supported nutrient.');
        }
        if (MeasurementAnalytics::days($period) <= self::DAILY_CHART_DAYS) {
            return array_values(array_map(fn (array $day): array => self::trendRow(
                ['start' => $day['date'], 'end' => $day['date'], 'partial' => false], [$day], $field, $day,
            ), $days));
        }

        $weeks = [];
        foreach (WorkoutAnalytics::weeks($period) as $week) {
            $bucket = [];
            for ($date = $week['start']; $date <= $week['end']; $date = $date->addDay()) {
                $bucket[] = $days[$date->toDateString()];
            }
            $weeks[] = self::trendRow($week, $bucket, $field);
        }

        return $weeks;
    }

    public static function unit(string $field): string
    {
        return $field === 'calories_kcal' ? 'kcal' : 'g';
    }

    /** @param  non-negative-int  $scale */
    public static function number(BigRational $value, int $scale = 3, bool $signed = false): string
    {
        $amount = FoodCatalog::format((string) $value->toScale($scale, RoundingMode::HalfUp));

        return MeasurementAnalytics::signed($amount, $signed);
    }

    public static function display(?BigRational $value, string $field, bool $signed = false): string
    {
        return $value === null ? __('Unavailable') : __(':value :unit', [
            'value' => self::number($value, signed: $signed), 'unit' => __(self::unit($field)),
        ]);
    }

    /**
     * @param  Period  $period
     * @param  array<string, Summary>  $totals
     * @return array<string, Day>
     */
    private static function days(User $owner, array $period, array $totals, bool $includeTargets = true): array
    {
        $values = $revisions = [];
        if ($includeTargets) {
            $start = $period['start']->toDateString();
            $columns = ['id', 'effective_from', ...array_keys(FoodCatalog::NUTRIENTS)];
            $targets = $owner->nutritionTargets();
            $effective = (clone $targets)->where('effective_from', '<', $start)->latest('effective_from')->latest('id')->first($columns);
            $values = NutritionTargetComparison::configuredValues($effective);
            $withinRange = (clone $targets)->whereBetween('effective_from', [$start, $period['end']->toDateString()])
                ->selectRaw('MAX(id)')->groupBy('effective_from');
            $revisions = $targets->whereIn('id', $withinRange)->get($columns)
                ->keyBy(fn ($target): string => $target->effective_from->toDateString())->all();
        }

        $days = [];
        for ($date = $period['start']; $date <= $period['end']; $date = $date->addDay()) {
            $key = $date->toDateString();
            if (isset($revisions[$key])) {
                $values = NutritionTargetComparison::configuredValues($revisions[$key]);
            }
            $days[$key] = [
                'date' => $date, 'totals' => $totals[$key] ?? FoodDiaryTotals::emptySummary(),
                'targets' => $values,
            ];
        }

        return $days;
    }

    /**
     * @param  array<string, Summary>|list<Summary>  $totals
     * @return Intake
     */
    private static function intake(array $totals, string $field): array
    {
        $sum = BigDecimal::zero();
        $days = 0;
        $estimated = false;
        foreach ($totals as $summary) {
            $amount = FoodDiaryTotals::completeAmount($summary, $field);
            if ($amount !== null) {
                $sum = $sum->plus($amount);
                $days++;
                $estimated = $estimated || $summary['estimated'];
            }
        }

        return ['average' => self::mean($sum, $days), 'days' => $days, 'estimated' => $estimated];
    }

    /**
     * @param  array<string, Day>|list<Day>  $days
     * @return Matched
     */
    private static function matched(array $days, string $field): array
    {
        $logged = $targets = BigDecimal::zero();
        $count = 0;
        $estimated = false;
        foreach ($days as $day) {
            $target = $day['targets'][$field] ?? null;
            $amount = FoodDiaryTotals::completeAmount($day['totals'], $field);
            if ($target !== null && $amount !== null) {
                $logged = $logged->plus($amount);
                $targets = $targets->plus($target);
                $count++;
                $estimated = $estimated || $day['totals']['estimated'];
            }
        }

        return [
            'days' => $count, 'logged' => self::mean($logged, $count), 'target' => self::mean($targets, $count),
            'percent' => $count === 0 ? null : $logged->toBigRational()->multipliedBy(100)->dividedBy($targets),
            'estimated' => $estimated,
        ];
    }

    private static function mean(BigDecimal $sum, int $days): ?BigRational
    {
        return $days === 0 ? null : $sum->toBigRational()->dividedBy($days);
    }

    /** @return Coverage */
    private static function coverage(int $calendar, int $logged): array
    {
        return [
            'calendar' => $calendar, 'logged' => $logged, 'missing' => $calendar - $logged,
            'percent' => BigRational::of($logged)->multipliedBy(100)->dividedBy($calendar),
        ];
    }

    /** @return Change */
    private static function change(?BigRational $current, ?BigRational $previous): array
    {
        $amount = $current === null || $previous === null ? null : $current->minus($previous);

        return [
            'amount' => $amount,
            'relative' => $amount !== null && $previous->isPositive() ? $amount->multipliedBy(100)->dividedBy($previous) : null,
        ];
    }

    /**
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, partial: bool}  $period
     * @param  list<Day>  $days
     * @param  Day|null  $daily
     * @return Row
     */
    private static function trendRow(array $period, array $days, string $field, ?array $daily = null): array
    {
        $totals = array_column($days, 'totals');

        return [
            'start' => $period['start'], 'end' => $period['end'], 'partial' => $period['partial'],
            'loggedDays' => count(array_filter($totals, fn (array $summary): bool => $summary['count'] > 0)),
            'intake' => self::intake($totals, $field),
            'incompleteDays' => count(array_filter($totals, fn (array $summary): bool => $summary['nutrients'][$field]['incomplete'])),
            'subtotal' => $daily === null || ! $daily['totals']['nutrients'][$field]['incomplete'] ? null : $daily['totals']['nutrients'][$field]['amount'],
            'estimated' => in_array(true, array_column($totals, 'estimated'), true),
            'applicableTarget' => $daily['targets'][$field] ?? null, 'matched' => self::matched($days, $field),
        ];
    }
}
