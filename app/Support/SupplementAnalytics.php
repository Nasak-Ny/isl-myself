<?php

namespace App\Support;

use App\Models\Supplement;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * @phpstan-import-type Period from MeasurementAnalytics
 * @phpstan-import-type Row from SupplementTimeline
 *
 * @phpstan-type Counts array{recorded: int, unplanned: int, eligible: int, closedRecorded: int}
 * @phpstan-type Amounts array<string, BigDecimal>
 * @phpstan-type Bucket array{start: CarbonImmutable, end: CarbonImmutable, counts: Counts, amounts: Amounts}
 * @phpstan-type Report array{
 *     totals: Counts,
 *     products: list<array{name: string, counts: Counts, amounts: Amounts}>,
 *     trend: list<Bucket>
 * }
 */
final class SupplementAnalytics
{
    private const EMPTY_COUNTS = ['recorded' => 0, 'unplanned' => 0, 'eligible' => 0, 'closedRecorded' => 0];

    /**
     * @param  Collection<int, Supplement>  $products
     * @param  Period  $period
     * @return Report
     */
    public static function report(Collection $products, array $period, CarbonImmutable $now, bool $daily = false): array
    {
        $buckets = WorkoutAnalytics::weeks($period);
        if ($daily) {
            $buckets = [];
            for ($day = $period['start']; $day <= $period['end']; $day = $day->addDay()) {
                $buckets[$day->toDateString()] = ['start' => $day, 'end' => $day];
            }
        }
        $timelines = SupplementTimeline::forPeriod($products, $period, $now);
        $totals = self::EMPTY_COUNTS;
        $summaries = [];
        $trend = [];
        $singleSupplement = count($timelines) === 1;

        foreach ($timelines as $timeline) {
            $counts = self::EMPTY_COUNTS;
            $amounts = [];
            $today = $timeline->today->toDateString();

            foreach ($buckets as $key => $dates) {
                $trend[$key] ??= ['start' => $dates['start'], 'end' => $dates['end'], 'counts' => self::EMPTY_COUNTS, 'amounts' => []];
                $bucket = self::EMPTY_COUNTS;
                $bucketAmounts = [];
                for ($day = $dates['start']; $day <= $dates['end'] && $day->toDateString() <= $today; $day = $day->addDay()) {
                    foreach ($timeline->rows($day) as $row) {
                        self::accumulate($row, $day->toDateString() < $today, $bucket, $bucketAmounts);
                    }
                }

                foreach ($bucket as $metric => $count) {
                    $counts[$metric] += $count;
                    $trend[$key]['counts'][$metric] += $count;
                }
                foreach ($bucketAmounts as $unit => $sum) {
                    $amounts[$unit] = ($amounts[$unit] ?? BigDecimal::zero())->plus($sum);
                }
                if ($singleSupplement) {
                    $trend[$key]['amounts'] = $bucketAmounts;
                }
            }

            foreach ($counts as $metric => $count) {
                $totals[$metric] += $count;
            }
            $summaries[] = ['name' => $timeline->supplement->name, 'counts' => $counts, 'amounts' => $amounts];
        }

        return ['totals' => $totals, 'products' => $summaries, 'trend' => array_values($trend)];
    }

    /**
     * @param  Row  $row
     * @param  Counts  $counts
     * @param  Amounts  $amounts
     */
    private static function accumulate(array $row, bool $closed, array &$counts, array &$amounts): void
    {
        $status = $row['status'];
        if ($status === 'unplanned') {
            $counts['unplanned']++;
        } else {
            $counts['recorded'] += (int) ($status === 'recorded');
            if ($closed) {
                $counts['eligible']++;
                $counts['closedRecorded'] += (int) ($status === 'recorded');
            }
        }

        $intake = $row['intake'];
        if ($intake?->recorded_at !== null && $intake->amount !== null) {
            $amounts[$intake->unit] = ($amounts[$intake->unit] ?? BigDecimal::zero())->plus($intake->amount);
        }
    }

    /** @param Counts $counts */
    public static function percentage(array $counts): ?int
    {
        return $counts['eligible'] === 0 ? null : (int) round(100 * $counts['closedRecorded'] / $counts['eligible']);
    }
}
