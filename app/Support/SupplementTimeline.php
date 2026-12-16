<?php

namespace App\Support;

use App\Models\Supplement;
use App\Models\SupplementIntake;
use App\Models\SupplementScheduleWindow;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as Models;
use Illuminate\Support\Collection;

/**
 * @phpstan-import-type Period from MeasurementAnalytics
 *
 * @phpstan-type Row array{window: SupplementScheduleWindow|null, intake: SupplementIntake|null, status: string, editable: bool}
 */
final class SupplementTimeline
{
    public const STATUSES = [
        'recorded' => 'Recorded planned',
        'unrecorded' => 'Not recorded',
        'unplanned' => 'Unplanned',
    ];

    public readonly CarbonImmutable $today;

    /** @var Collection<string, Models<int, SupplementIntake>> */
    private Collection $byDate;

    public function __construct(public readonly Supplement $supplement, CarbonImmutable $now)
    {
        $this->today = $supplement->localDate($now);
        $this->byDate = $supplement->intakes->groupBy(fn (SupplementIntake $entry): string => $entry->local_date->toDateString());
    }

    /**
     * @param  Models<int, Supplement>  $products
     * @param  Period  $period
     * @return list<self>
     */
    public static function forPeriod(Models $products, array $period, CarbonImmutable $now): array
    {
        $first = $period['start']->toDateString();
        $last = $period['end']->toDateString();
        $products->load([
            'scheduleWindows' => fn ($windows) => $windows->where('starts_on', '<=', $last)->where('paused', false)
                ->where(fn ($dates) => $dates->whereNull('ends_on')->orWhere('ends_on', '>', $first))->orderBy('id'),
            'intakes' => fn ($intakes) => $intakes->whereBetween('local_date', [$first, $last])->with('scheduleWindow')->orderBy('id'),
        ]);

        return array_values($products->map(fn (Supplement $product): self => new self($product, $now))->all());
    }

    /** @return list<Row> */
    public function rows(CarbonImmutable $date): array
    {
        $key = $date->toDateString();
        if ($key > $this->today->toDateString()) {
            return [];
        }

        $day = CarbonImmutable::parse($key, $this->supplement->timezone);
        $intakes = $this->byDate->get($key) ?? new Models;
        $planned = $intakes->whereNotNull('schedule_window_id')->keyBy('schedule_window_id');
        $editable = $this->supplement->archived_at === null && Supplement::allowsCorrectionDate($key, $this->today);
        $slots = [];
        foreach ($this->supplement->scheduleWindows as $window) {
            if ($window->isEligibleOn($day)) {
                $intake = $planned->get($window->id);
                $slots[$window->id] = [
                    'window' => $window, 'intake' => $intake, 'editable' => $editable,
                    'status' => $intake?->recorded_at === null ? 'unrecorded' : 'recorded',
                ];
            }
        }

        $unplanned = [];
        foreach ($intakes as $intake) {
            if ($intake->recorded_at === null) {
                continue;
            }

            $window = $intake->scheduleWindow;
            if ($window === null) {
                $unplanned[] = ['window' => null, 'intake' => $intake, 'status' => 'unplanned', 'editable' => $editable];
            } elseif (! isset($slots[$window->id])) {
                $slots[$window->id] = ['window' => $window, 'intake' => $intake, 'status' => 'recorded', 'editable' => false];
            }
        }

        return [...array_values($slots), ...$unplanned];
    }
}
