<?php

namespace App\Support;

use App\Models\CardioActivity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * @phpstan-import-type Period from MeasurementAnalytics
 *
 * @phpstan-type ActivityTotals array{activities: int, duration: int, distance: int, distanceEntries: int, count: int, countEntries: int, rateDistance: int, rateDuration: int, rateEntries: int}
 * @phpstan-type Report array{activities: int, activeDays: int, duration: int, types: array<string, ActivityTotals>, durationByDate: array<string, int>}
 * @phpstan-type Preview array{activities: int, activeDays: int, duration: int, recent: list<CardioActivity>}
 * @phpstan-type DurationBucket array{start: CarbonImmutable, end: CarbonImmutable, duration: ?int}
 */
final class CardioAnalytics
{
    /** @param Period $period
     * @return Report
     */
    public static function report(User $owner, array $period): array
    {
        if (MeasurementAnalytics::days($period) < 1 || MeasurementAnalytics::days($period) > MeasurementAnalytics::MAX_DAYS) {
            throw new InvalidArgumentException('Expected a bounded cardio analytics period.');
        }

        $comparable = 'distance_metres > 0 AND duration_seconds > 0';
        $rows = self::inPeriod($owner, $period)
            ->selectRaw('activity_date, activity_type, COUNT(*) AS activities, SUM(duration_seconds) AS duration')
            ->selectRaw('SUM(distance_metres) AS distance, COUNT(distance_metres) AS distance_entries')
            ->selectRaw('SUM(activity_count) AS metric_count, COUNT(activity_count) AS count_entries')
            ->selectRaw("SUM(CASE WHEN $comparable THEN distance_metres ELSE 0 END) AS rate_distance")
            ->selectRaw("SUM(CASE WHEN $comparable THEN duration_seconds ELSE 0 END) AS rate_duration")
            ->selectRaw("SUM(CASE WHEN $comparable THEN 1 ELSE 0 END) AS rate_entries")
            ->groupBy('activity_date', 'activity_type')->toBase()->get();

        $types = [];
        $durationByDate = [];
        $activityCount = 0;
        foreach ($rows as $row) {
            $type = (string) $row->activity_type;
            $date = (string) $row->activity_date;
            $activities = (int) $row->activities;
            $duration = (int) $row->duration;
            $activityCount += $activities;
            $durationByDate[$date] = ($durationByDate[$date] ?? 0) + $duration;

            $dailyTotals = [
                'activities' => $activities, 'duration' => $duration,
                'distance' => (int) $row->distance, 'distanceEntries' => (int) $row->distance_entries,
                'count' => (int) $row->metric_count, 'countEntries' => (int) $row->count_entries,
                'rateDistance' => (int) $row->rate_distance, 'rateDuration' => (int) $row->rate_duration,
                'rateEntries' => (int) $row->rate_entries,
            ];
            foreach ($dailyTotals as $metric => $value) {
                $types[$type][$metric] = ($types[$type][$metric] ?? 0) + $value;
            }
        }

        return [
            'activities' => $activityCount,
            'activeDays' => count($durationByDate),
            'duration' => array_sum($durationByDate),
            'types' => $types,
            'durationByDate' => $durationByDate,
        ];
    }

    /**
     * @param  Period  $period
     * @return Preview
     */
    public static function preview(User $owner, array $period, int $limit): array
    {
        $report = self::report($owner, $period);
        $recent = $report['activities'] === 0 ? [] : self::inPeriod($owner, $period)
            ->latest('activity_date')->latest('id')->limit($limit)
            ->get(['id', 'activity_date', 'activity_type', 'duration_seconds', 'distance_metres', 'activity_count', 'intensity'])->all();

        return [
            'activities' => $report['activities'], 'activeDays' => $report['activeDays'],
            'duration' => $report['duration'], 'recent' => array_values($recent),
        ];
    }

    /**
     * @param  Period  $period
     * @return Builder<CardioActivity>
     */
    private static function inPeriod(User $owner, array $period): Builder
    {
        return $owner->cardioActivities()->getQuery()
            ->whereBetween('activity_date', [$period['start']->toDateString(), $period['end']->toDateString()]);
    }

    /**
     * @param  Period  $period
     * @param  array<string, int>  $durationByDate
     * @return list<DurationBucket>
     */
    public static function durationTrend(array $period, array $durationByDate): array
    {
        if (MeasurementAnalytics::days($period) <= 30) {
            $buckets = [];
            for ($date = $period['start']; $date <= $period['end']; $date = $date->addDay()) {
                $buckets[] = ['start' => $date, 'end' => $date, 'duration' => $durationByDate[$date->toDateString()] ?? null];
            }

            return $buckets;
        }

        return array_values(array_map(function (array $week) use ($durationByDate): array {
            $duration = null;
            for ($date = $week['start']; $date <= $week['end']; $date = $date->addDay()) {
                $value = $durationByDate[$date->toDateString()] ?? null;
                if ($value !== null) {
                    $duration = ($duration ?? 0) + $value;
                }
            }

            return ['start' => $week['start'], 'end' => $week['end'], 'duration' => $duration];
        }, WorkoutAnalytics::weeks($period)));
    }
}
