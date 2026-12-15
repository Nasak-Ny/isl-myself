<?php

namespace App\Support;

use App\Models\HabitScheduleWindow;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final class HabitCalendar
{
    public const CORRECTION_DAYS = 30;

    public static function now(): CarbonImmutable
    {
        return now()->toImmutable()->setTimezone(config()->string('app.timezone'))->startOfSecond();
    }

    public static function nextMonday(CarbonImmutable $local): CarbonImmutable
    {
        return $local->startOfWeek(CarbonInterface::MONDAY)->addWeek()->startOfDay();
    }

    public static function isEligible(HabitScheduleWindow $window, CarbonImmutable $local): bool
    {
        if ($window->paused || $window->starts_at > $local || ($window->ends_at !== null && $window->ends_at <= $local)) {
            return false;
        }

        return self::matchesWeekday($window, $local);
    }

    public static function coversDay(HabitScheduleWindow $window, CarbonImmutable $day, CarbonImmutable $now): bool
    {
        $start = $day->startOfDay();
        $end = $start->addDay()->startOfDay();

        return ! $window->paused && $window->starts_at <= $now
            && max($window->starts_at, $start) < min($window->ends_at ?? $end, $end)
            && self::matchesWeekday($window, $start);
    }

    public static function allowsCorrectionDate(string $date, CarbonImmutable $local): bool
    {
        return $date >= $local->subDays(self::CORRECTION_DAYS - 1)->toDateString() && $date <= $local->toDateString();
    }

    /** @param iterable<HabitScheduleWindow> $windows */
    public static function effectiveWeeklyTarget(int $target, CarbonImmutable $local, iterable $windows): int
    {
        $start = $local->startOfWeek(CarbonInterface::MONDAY);
        $end = $start->addWeek()->startOfDay();
        $eligible = [];
        foreach ($windows as $window) {
            if ($window->paused || $window->mode !== 'weekly_target') {
                continue;
            }

            $opens = max($start, $window->starts_at);
            $closes = min($end, $window->ends_at ?? $end);
            if ($opens >= $closes) {
                continue;
            }

            for ($day = $opens->setTimezone($local->timezone)->startOfDay(); $day < $closes; $day = $day->addDay()->startOfDay()) {
                $eligible[$day->toDateString()] = true;
            }
        }

        return min($target, count($eligible));
    }

    public static function scheduleLabel(HabitScheduleWindow $schedule): string
    {
        return match ($schedule->mode) {
            'daily' => __('Daily'),
            'weekdays' => implode(', ', array_map(fn (int $day): string => __(HabitScheduleWindow::WEEKDAYS[$day]), $schedule->weekdays ?? [])),
            'weekly_target' => trans_choice(':count day per week|:count days per week', $schedule->weekly_target ?? 0),
        };
    }

    private static function matchesWeekday(HabitScheduleWindow $window, CarbonImmutable $local): bool
    {
        return $window->mode !== 'weekdays' || in_array($local->dayOfWeekIso, $window->weekdays ?? [], true);
    }
}
