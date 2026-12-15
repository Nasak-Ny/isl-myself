<?php

namespace App\Support;

use App\Models\Habit;
use App\Models\HabitCompletion;
use App\Models\HabitScheduleWindow;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * @phpstan-import-type Period from MeasurementAnalytics
 *
 * @phpstan-type Day array{date: CarbonImmutable, state: string, window: ?HabitScheduleWindow, checked: bool, closed: bool, revision: int, canCorrect: bool}
 */
final class HabitTimeline
{
    public const STATES = ['completed' => 'Completed', 'not_recorded' => 'Not recorded', 'skipped' => 'Skipped', 'in_progress' => 'In progress'];

    /** @var Collection<string, HabitCompletion> */
    private Collection $completions;

    private CarbonImmutable $local;

    public function __construct(public readonly Habit $habit, private CarbonImmutable $now)
    {
        $this->local = $now->setTimezone($habit->timezone);
        $this->completions = $habit->completions->keyBy(fn (HabitCompletion $entry): string => $entry->local_date->toDateString());
    }

    /** @param Collection<int, Habit> $habits
     * @param  Period  $period
     */
    public static function load(Collection $habits, array $period, CarbonImmutable $now): void
    {
        $appZone = $now->timezone;
        $earliest = $period['start']->subDay()->setTimezone($appZone);
        $latest = $period['end']->addDays(2)->setTimezone($appZone);
        $habits->load([
            'scheduleWindows' => fn ($windows) => $windows->unendedAt($earliest)->where('starts_at', '<', $latest)
                ->where('starts_at', '<=', $now)->latest('starts_at')->latest('id'),
            'completions' => fn ($entries) => $entries
                ->whereBetween('local_date', [$period['start']->toDateString(), $period['end']->toDateString()])
                ->select(['id', 'habit_id', 'local_date', 'completed_at', 'revision']),
        ]);
    }

    /** @param Period $period
     * @return Period|null
     */
    public function bounds(array $period): ?array
    {
        $start = max($period['start'], MeasurementAnalytics::civilDate($this->habit->created_at->copy()->setTimezone($this->local->timezone)->toDateString()));
        $end = min($period['end'], MeasurementAnalytics::civilDate($this->local->toDateString()));
        if ($this->habit->archived_at !== null) {
            $end = min($end, MeasurementAnalytics::civilDate($this->habit->archived_at->setTimezone($this->local->timezone)->toDateString()));
        }

        return $start <= $end ? ['start' => $start, 'end' => $end] : null;
    }

    public function today(): string
    {
        return $this->local->toDateString();
    }

    /** @return Day */
    public function day(CarbonImmutable $date): array
    {
        $key = $date->toDateString();
        $localDay = CarbonImmutable::parse($key, $this->local->timezone);
        $window = $this->habit->scheduleWindows->first(fn (HabitScheduleWindow $candidate): bool => HabitCalendar::coversDay($candidate, $localDay, $this->now));
        $completion = $this->completions->get($key);
        $checked = $completion?->completed_at !== null;
        $closed = $key < $this->today();

        return [
            'date' => $date, 'window' => $window, 'checked' => $checked, 'closed' => $closed, 'revision' => $completion->revision ?? 0,
            'state' => match (true) {
                $checked => 'completed',
                $window === null => 'skipped',
                ! $closed => 'in_progress',
                default => 'not_recorded',
            },
            'canCorrect' => $window !== null && $this->habit->status !== 'archived' && HabitCalendar::allowsCorrectionDate($key, $this->local),
        ];
    }
}
