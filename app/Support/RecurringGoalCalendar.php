<?php

namespace App\Support;

use App\Models\Goal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Generator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\LazyCollection;

/** @phpstan-type Period array{start: CarbonImmutable, end: CarbonImmutable} */
final class RecurringGoalCalendar
{
    public const FREQUENCIES = ['daily' => 'Daily', 'weekly' => 'Weekly'];

    public static function now(): CarbonImmutable
    {
        return now()->toImmutable()->setTimezone(config()->string('app.timezone'))->startOfSecond();
    }

    /** @return Period */
    public static function period(CarbonImmutable $local, string $frequency): array
    {
        $start = $frequency === 'weekly' ? $local->startOfWeek(CarbonInterface::MONDAY) : $local->startOfDay();
        $end = $frequency === 'weekly' ? $start->addWeek() : $start->addDay();

        return ['start' => $start, 'end' => $end->startOfDay()];
    }

    public static function nextMonday(CarbonImmutable $local): CarbonImmutable
    {
        return $local->startOfWeek(CarbonInterface::MONDAY)->addWeek()->startOfDay();
    }

    /** @param Period $period */
    public static function label(CarbonImmutable $startsOn, array $period): string
    {
        $start = $period['start']->toDateString() >= $startsOn->toDateString() ? $period['start'] : $startsOn;
        $end = $period['end']->subDay();

        return $start->toDateString() === $end->toDateString()
            ? DateDisplay::general($start)
            : DateDisplay::general($start).' – '.DateDisplay::general($end);
    }

    /** @return Paginator<int, array{start: CarbonImmutable, end: CarbonImmutable, state: string}> */
    public static function history(Goal $goal): Paginator
    {
        $pageName = 'historyPage';
        $page = Paginator::resolveCurrentPage($pageName);
        $perPage = 8;
        $offset = (min($page, intdiv(PHP_INT_MAX, $perPage)) - 1) * $perPage;
        $rows = LazyCollection::make(fn () => self::historyPeriods($goal, self::now()))->skip($offset)->take($perPage + 1)->all();
        $completed = $goal->periodCompletions()->whereNotNull('completed_at')
            ->whereIn('period_start', array_map(fn (array $row) => $row['start']->toDateString(), $rows))
            ->toBase()->pluck('period_start')->flip();

        foreach ($rows as &$row) {
            if ($completed->has($row['start']->toDateString())) {
                $row['state'] = 'Completed';
            }
        }

        return new Paginator(array_values($rows), $perPage, $page, ['path' => Paginator::resolveCurrentPath(), 'pageName' => $pageName]);
    }

    /** @return Generator<int, array{start: CarbonImmutable, end: CarbonImmutable, state: string}> */
    private static function historyPeriods(Goal $goal, CarbonImmutable $now): Generator
    {
        $windows = $goal->scheduleWindows()->where('starts_at', '<=', $now)->latest('starts_at')->latest('id')->lazy(32);
        $lastPeriod = null;

        foreach ($windows as $window) {
            $lastInstant = min($now, $window->ends_at ?? $now);

            while ($lastInstant >= $window->starts_at) {
                $period = self::period($lastInstant->setTimezone($goal->recurrence_timezone), $window->frequency);
                $key = $period['start']->toDateString();
                $lastInstant = $period['start']->subSecond();

                if ($key === $lastPeriod) {
                    continue;
                }

                $open = $period['end'] > $now && $goal->archived_at === null;
                // Timestamps have second precision, so an immediate archive may share a completion's timestamp.
                $boundaryOnly = $window->ends_at !== null && $window->ends_at <= max($period['start'], $window->starts_at);
                if (($open || $boundaryOnly) && ! $goal->periodCompletions()->where('period_start', $key)->whereNotNull('completed_at')->exists()) {
                    if ($open) {
                        $lastPeriod = $key;
                    }

                    continue;
                }

                // The latest window in the period determines whether a check-in was due at its close.
                $lastPeriod = $key;
                $skipped = $window->paused || ($window->ends_at !== null && $window->ends_at < $period['end']);

                yield [...$period, 'state' => $skipped ? 'Skipped' : 'Not recorded'];
            }
        }
    }
}
