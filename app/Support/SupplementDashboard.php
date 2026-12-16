<?php

namespace App\Support;

use App\Models\Supplement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * @phpstan-import-type ModuleLink from WorkspaceNavigation
 * @phpstan-import-type Period from MeasurementAnalytics
 * @phpstan-import-type Counts from SupplementAnalytics
 * @phpstan-import-type Bucket from SupplementAnalytics
 *
 * @phpstan-type IntakeRow array{key: string, date: CarbonImmutable, name: string, label: ?string, planned: ?string, actual: ?string, archived: bool}
 * @phpstan-type Day array{link: ModuleLink, date: string, planned: list<IntakeRow>, unplanned: list<IntakeRow>, recorded: int}
 * @phpstan-type Week array{link: ModuleLink, period: Period, counts: Counts, days: list<Bucket>}
 */
final class SupplementDashboard
{
    /**
     * @param  ModuleLink|null  $link  The visible and authorized Supplements destination.
     * @return Day|null
     */
    public static function day(User $owner, ?array $link, ?CarbonImmutable $selectedDate = null): ?array
    {
        if ($link === null || $owner->cannot('viewAny', Supplement::class)) {
            return null;
        }

        $now = CarbonImmutable::now();
        $utc = $now->utc()->startOfDay();
        $period = [
            'start' => $selectedDate ?? $utc->subDay(),
            'end' => $selectedDate ?? $utc->addDay(),
        ];
        $timelines = SupplementTimeline::forPeriod(self::products($owner), $period, $now);
        $planned = $unplanned = [];
        $recorded = 0;

        foreach ($timelines as $timeline) {
            $date = $selectedDate ?? $timeline->today;
            foreach ($timeline->rows($date) as $row) {
                $window = $row['window'];
                $intake = $row['intake'];
                $item = [
                    'key' => $window === null ? 'intake-'.$intake?->id : 'slot-'.$window->id,
                    'date' => $date,
                    'name' => $intake->supplement_name ?? $window->supplement_name ?? $timeline->supplement->name,
                    'label' => $window?->label,
                    'planned' => $window === null ? null : Supplement::quantityLabel($window->amount, $window->unit),
                    'actual' => $intake?->amount === null ? null : Supplement::quantityLabel($intake->amount, $intake->unit),
                    'archived' => $timeline->supplement->archived_at !== null,
                ];
                if ($window === null) {
                    $unplanned[] = $item;
                } else {
                    $planned[] = $item;
                    $recorded += (int) ($row['status'] === 'recorded');
                }
            }
        }

        return [
            'link' => $link, 'date' => ($selectedDate ?? $owner->preferences->localDate($now))->toDateString(),
            'planned' => $planned, 'unplanned' => $unplanned, 'recorded' => $recorded,
        ];
    }

    /**
     * @param  ModuleLink|null  $link  The visible and authorized Supplements destination.
     * @return Week|null
     */
    public static function week(User $owner, ?array $link, CarbonImmutable $day): ?array
    {
        if ($link === null || $owner->cannot('viewAny', Supplement::class)) {
            return null;
        }

        $period = MeasurementAnalytics::preset($day, 7);
        $report = SupplementAnalytics::report(self::products($owner), $period, CarbonImmutable::now(), daily: true);

        return ['link' => $link, 'period' => $period, 'counts' => $report['totals'], 'days' => $report['trend']];
    }

    /** @return Collection<int, Supplement> */
    private static function products(User $owner): Collection
    {
        return $owner->supplements()->orderBy('name')->orderBy('id')->get(['id', 'user_id', 'name', 'timezone', 'archived_at']);
    }
}
