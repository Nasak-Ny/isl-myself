<?php

namespace App\Support;

use App\Models\Habit;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * @phpstan-import-type Period from MeasurementAnalytics
 *
 * @phpstan-type Totals array{completions: int, scheduled: int, dailyDone: int, weeklyDays: int, weeklyCredited: int, weeklyTarget: int, weeks: int, weeksMet: int}
 * @phpstan-type Report array{totals: Totals, trend: list<array{start: CarbonImmutable, end: CarbonImmutable, totals: Totals}>}
 */
final class HabitAnalytics
{
    private const EMPTY_TOTALS = [
        'completions' => 0, 'scheduled' => 0, 'dailyDone' => 0, 'weeklyDays' => 0,
        'weeklyCredited' => 0, 'weeklyTarget' => 0, 'weeks' => 0, 'weeksMet' => 0,
    ];

    /**
     * @param  Collection<int, Habit>  $habits
     * @param  Period  $period
     * @return Report
     */
    public static function report(Collection $habits, array $period, CarbonImmutable $now): array
    {
        $weeks = WorkoutAnalytics::weeks($period);
        $readPeriod = ['start' => $period['start']->startOfWeek(CarbonInterface::MONDAY), 'end' => $period['end']];
        HabitTimeline::load($habits, $readPeriod, $now);
        $timelines = $habits->map(fn (Habit $habit): HabitTimeline => new HabitTimeline($habit, $now));
        $bounds = $timelines->map(fn (HabitTimeline $timeline): ?array => $timeline->bounds($readPeriod));
        $total = self::EMPTY_TOTALS;
        $trend = [];

        foreach ($weeks as $week) {
            $bucket = self::EMPTY_TOTALS;
            $sunday = $week['monday']->addDays(6);
            foreach ($timelines as $index => $timeline) {
                $span = $bounds[$index];
                if ($span === null) {
                    continue;
                }

                $weeklyEligible = 0;
                $weeklyDone = 0;
                $weeklyTarget = 0;
                for ($date = max($week['monday'], $span['start']); $date <= min($week['end'], $span['end']); $date = $date->addDay()) {
                    $day = $timeline->day($date);
                    $window = $day['window'];
                    if ($date >= $week['start']) {
                        $bucket['completions'] += (int) $day['checked'];
                        if ($day['closed'] && $window !== null && $window->mode !== 'weekly_target') {
                            $bucket['scheduled']++;
                            $bucket['dailyDone'] += (int) $day['checked'];
                        }
                    }
                    if ($window?->weekly_target !== null) {
                        $weeklyEligible++;
                        $weeklyDone += (int) $day['checked'];
                        $weeklyTarget = $window->weekly_target;
                    }
                }

                $target = min($weeklyEligible, $weeklyTarget);
                if ($target > 0 && $week['end']->eq($sunday) && $sunday->toDateString() < $timeline->today()) {
                    $bucket['weeklyDays'] += $weeklyDone;
                    $bucket['weeklyCredited'] += min($weeklyDone, $target);
                    $bucket['weeklyTarget'] += $target;
                    $bucket['weeks']++;
                    $bucket['weeksMet'] += (int) ($weeklyDone >= $target);
                }
            }

            foreach ($bucket as $field => $value) {
                $total[$field] += $value;
            }
            if ($habits->count() === 1) {
                $trend[] = ['start' => $week['start'], 'end' => $week['end'], 'totals' => $bucket];
            }
        }

        return ['totals' => $total, 'trend' => $trend];
    }

    public static function percentage(int $done, int $target): ?int
    {
        return $target === 0 ? null : (int) round(100 * $done / $target);
    }
}
