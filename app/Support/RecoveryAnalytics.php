<?php

namespace App\Support;

use App\Models\RecoveryEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * @phpstan-import-type Period from MeasurementAnalytics
 *
 * @phpstan-type Metric array{average: ?float, days: int}
 * @phpstan-type Bucket array{start: CarbonImmutable, end: CarbonImmutable, days: int, average: ?float}
 * @phpstan-type Report array{loggedDays: int, metrics: array<string, Metric>, byDate: array<string, array<string, int|null>>}
 */
final class RecoveryAnalytics
{
    public const METRICS = [
        'sleep_duration_seconds' => ['average' => 'Average sleep duration', 'trend' => 'Sleep duration trend'],
        'sleep_quality' => ['average' => 'Average sleep quality', 'trend' => 'Sleep quality trend'],
        'energy' => ['average' => 'Average energy', 'trend' => 'Energy trend'],
        'muscle_soreness' => ['average' => 'Average muscle soreness', 'trend' => 'Muscle soreness trend'],
    ];

    /**
     * @param  Period  $period
     * @return Report
     */
    public static function report(User $owner, array $period): array
    {
        $days = MeasurementAnalytics::days($period);
        if ($days < 1 || $days > MeasurementAnalytics::MAX_DAYS) {
            throw new InvalidArgumentException('Expected a bounded recovery analytics period.');
        }

        $fields = array_keys(self::METRICS);
        $byDate = [];
        $start = max(RecoveryEntry::EARLIEST_DATE, $period['start']->toDateString());
        $end = $period['end']->toDateString();
        if ($start <= $end) {
            $entries = $owner->recoveryEntries()
                ->whereBetween('recovery_date', [$start, $end])
                ->get(['recovery_date', ...$fields]);

            foreach ($entries as $entry) {
                $byDate[$entry->recovery_date->toDateString()] = $entry->only($fields);
            }
        }

        $metrics = [];
        foreach ($fields as $field) {
            $metrics[$field] = self::average(array_column($byDate, $field));
        }

        return ['loggedDays' => count($byDate), 'metrics' => $metrics, 'byDate' => $byDate];
    }

    /**
     * @param  Period  $period
     * @param  Report['byDate']  $byDate
     * @return list<Bucket>
     */
    public static function trend(array $period, array $byDate, string $field): array
    {
        $buckets = [];
        if (MeasurementAnalytics::days($period) <= 30) {
            for ($date = $period['start']; $date <= $period['end']; $date = $date->addDay()) {
                $buckets[] = ['start' => $date, 'end' => $date, ...self::average([$byDate[$date->toDateString()][$field] ?? null])];
            }

            return $buckets;
        }

        foreach (WorkoutAnalytics::weeks($period) as $week) {
            $values = [];
            for ($date = $week['start']; $date <= $week['end']; $date = $date->addDay()) {
                $values[] = $byDate[$date->toDateString()][$field] ?? null;
            }
            $buckets[] = ['start' => $week['start'], 'end' => $week['end'], ...self::average($values)];
        }

        return $buckets;
    }

    /**
     * @param  list<int|null>  $values
     * @return Metric
     */
    private static function average(array $values): array
    {
        $recorded = array_filter($values, fn (?int $value): bool => $value !== null);
        $days = count($recorded);

        return ['average' => $days === 0 ? null : (float) (array_sum($recorded) / $days), 'days' => $days];
    }
}
