<?php

namespace App\Support;

use App\Models\Supplement;
use App\Models\SupplementIntake;
use App\Models\SupplementScheduleWindow;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * @phpstan-type PlannedSlot array{window: SupplementScheduleWindow, intake: SupplementIntake|null, editable: bool}
 * @phpstan-type Product array{supplement: Supplement, day: CarbonImmutable, slots: list<PlannedSlot>, unplanned: list<SupplementIntake>}
 */
final class SupplementChecklist
{
    /** @return array<int, Product> */
    public static function today(User $owner, CarbonImmutable $now): array
    {
        $utc = $now->utc();
        $dates = [$utc->subDay()->toDateString(), $utc->addDay()->toDateString()];
        $supplements = $owner->supplements()->where(fn (Builder $products) => $products->whereNull('archived_at')
            ->orWhereHas('intakes', fn (Builder $intakes) => $intakes->whereBetween('local_date', $dates)->whereNotNull('recorded_at')))
            ->with([
                'scheduleWindows' => fn ($windows) => $windows->where('starts_on', '<=', $dates[1])
                    ->where(fn ($period) => $period->whereNull('ends_on')->orWhere('ends_on', '>', $dates[0]))
                    ->where('paused', false)->orderBy('id'),
                'intakes' => fn ($intakes) => $intakes->whereBetween('local_date', $dates)->with('scheduleWindow')->orderBy('id'),
            ])->orderBy('name')->orderBy('id')->get();

        $products = [];
        foreach ($supplements as $supplement) {
            $day = $supplement->localDate($now);
            $intakes = $supplement->intakes->filter(fn (SupplementIntake $entry): bool => $entry->local_date->toDateString() === $day->toDateString());
            $logged = $intakes->filter(fn (SupplementIntake $entry): bool => $entry->recorded_at !== null && $entry->amount !== null);
            $archived = $supplement->archived_at !== null;
            if ($archived && $logged->isEmpty()) {
                continue;
            }

            $planned = $intakes->whereNotNull('schedule_window_id')->keyBy('schedule_window_id');
            $slots = [];
            if (! $archived) {
                foreach ($supplement->scheduleWindows as $window) {
                    if ($window->isEligibleOn($day)) {
                        $slots[$window->id] = ['window' => $window, 'intake' => $planned->get($window->id), 'editable' => true];
                    }
                }
            }

            foreach ($logged as $entry) {
                $window = $entry->scheduleWindow;
                if ($window !== null && ! isset($slots[$window->id])) {
                    $slots[$window->id] = ['window' => $window, 'intake' => $entry, 'editable' => false];
                }
            }

            $products[$supplement->id] = [
                'supplement' => $supplement, 'day' => $day, 'slots' => array_values($slots),
                'unplanned' => array_values($logged->whereNull('schedule_window_id')->all()),
            ];
        }

        return $products;
    }
}
