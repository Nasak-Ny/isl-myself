<?php

namespace App\Support;

use App\Models\HabitCompletion;
use App\Models\HabitScheduleWindow;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * @phpstan-type Control array{date: string, scheduleId: int, revision: int, checked: bool}
 * @phpstan-type Week array{completed: int, target: int, configuredTarget: int, start: CarbonImmutable, end: CarbonImmutable}
 * @phpstan-type Row array{id: int, name: string, category: ?string, timezone: string, control: Control, week: Week|null}
 * @phpstan-type Checklist array{daily: list<Row>, weekly: list<Row>}
 */
final class HabitChecklist
{
    /** @return Checklist */
    public static function today(User $owner, CarbonImmutable $now): array
    {
        $earliest = $now->subDays(8);
        $habits = $owner->habits()->where('status', 'active')->orderBy('name')->orderBy('id')->with([
            'scheduleWindows' => fn ($windows) => $windows->unendedAt($earliest)->where('starts_at', '<=', $now),
            'completions' => fn ($completions) => $completions
                ->whereBetween('local_date', [$earliest->toDateString(), $now->addDay()->toDateString()])
                ->select(['id', 'habit_id', 'local_date', 'completed_at', 'revision']),
        ])->get(['id', 'name', 'category', 'timezone']);

        $daily = [];
        $weekly = [];
        foreach ($habits as $habit) {
            $local = $now->setTimezone($habit->timezone);
            $schedule = $habit->scheduleWindows->first(fn (HabitScheduleWindow $window): bool => HabitCalendar::isEligible($window, $local));
            if ($schedule === null) {
                continue;
            }

            $date = $local->toDateString();
            $completion = $habit->completions->first(fn (HabitCompletion $entry): bool => $entry->local_date->toDateString() === $date);
            $row = [
                'id' => $habit->id, 'name' => $habit->name, 'category' => $habit->category, 'timezone' => $habit->timezone,
                'control' => [
                    'date' => $date, 'scheduleId' => $schedule->id,
                    'revision' => $completion->revision ?? 0, 'checked' => $completion?->completed_at !== null,
                ],
                'week' => null,
            ];
            if ($schedule->weekly_target === null) {
                $daily[] = $row;

                continue;
            }

            $start = $local->startOfWeek(CarbonInterface::MONDAY);
            $startDate = $start->toDateString();
            $row['week'] = [
                'completed' => $habit->completions->filter(function (HabitCompletion $entry) use ($startDate, $date): bool {
                    $entryDate = $entry->local_date->toDateString();

                    return $entry->completed_at !== null && $entryDate >= $startDate && $entryDate <= $date;
                })->count(),
                'target' => HabitCalendar::effectiveWeeklyTarget($schedule->weekly_target, $local, $habit->scheduleWindows),
                'configuredTarget' => $schedule->weekly_target,
                'start' => $start,
                'end' => $start->addDays(6),
            ];
            $weekly[] = $row;
        }

        return ['daily' => $daily, 'weekly' => $weekly];
    }
}
