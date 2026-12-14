<?php

namespace App\Support;

use App\Models\RecoveryEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

/**
 * @phpstan-import-type ModuleLink from WorkspaceNavigation
 * @phpstan-import-type Period from MeasurementAnalytics
 * @phpstan-import-type Readings from RecoveryAnalytics
 * @phpstan-import-type Metric from RecoveryAnalytics
 * @phpstan-import-type Bucket from RecoveryAnalytics
 *
 * @phpstan-type Week array{period: Period, loggedDays: int, metrics: array<string, Metric>, sleep: list<Bucket>}
 * @phpstan-type Summary array{link: ModuleLink, date: string, readings: Readings|null, canOpen: bool, week: Week|null}
 */
final class RecoveryDashboard
{
    /**
     * @param  ModuleLink|null  $link  The visible and authorized Recovery destination.
     * @return Summary|null
     */
    public static function summarize(User $owner, ?array $link, CarbonImmutable $day, bool $weekly = false): ?array
    {
        if ($link === null || Gate::forUser($owner)->denies('viewAny', RecoveryEntry::class)) {
            return null;
        }

        $date = $day->toDateString();
        $period = MeasurementAnalytics::preset($day, $weekly ? 7 : 1);
        $report = RecoveryAnalytics::report($owner, $period);
        $readings = $report['byDate'][$date] ?? null;

        return [
            'link' => $link,
            'date' => $date,
            'readings' => $readings,
            'canOpen' => ! $weekly && ($readings !== null || $date <= $owner->preferences->localDate()->toDateString()),
            'week' => $weekly ? [
                'period' => $period,
                'loggedDays' => $report['loggedDays'],
                'metrics' => $report['metrics'],
                'sleep' => RecoveryAnalytics::trend($period, $report['byDate'], 'sleep_duration_seconds'),
            ] : null,
        ];
    }
}
