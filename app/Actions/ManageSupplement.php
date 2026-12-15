<?php

namespace App\Actions;

use App\Models\Supplement;
use App\Models\SupplementScheduleWindow;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** @phpstan-import-type PlanSlot from SupplementScheduleWindow */
final class ManageSupplement
{
    /** @param array<string, mixed> $draft */
    public function save(User $user, array $draft, ?int $id, ?int $revision, ?string $token): Supplement
    {
        $input = $this->validate($draft);

        return DB::transaction(function () use ($user, $input, $id, $revision, $token): Supplement {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $gate = Gate::forUser($owner);
            $details = [
                'name' => trim($input['name']), 'unit' => $input['unit'],
                'default_amount' => $this->decimal($input['default_amount']),
            ];

            if ($id === null) {
                $gate->authorize('create', Supplement::class);
                abort_if($token === null, 404);
                $existing = $owner->supplements()->where('creation_token', $token)->first();
                if ($existing !== null) {
                    return $existing;
                }

                $supplement = $owner->supplements()->forceCreate([
                    ...$details, 'timezone' => $owner->preferences->timezone, 'creation_token' => $token, 'unit_locked' => $input['slots'] !== [],
                ]);
                $slots = $this->snapshots($supplement, $input['slots'], new Collection);
                $this->startWindows($supplement, $slots, $supplement->localDate()->toDateString());

                return $supplement;
            }

            $supplement = $owner->supplements()->lockForUpdate()->findOrFail($id);
            $gate->authorize('update', $supplement);
            $this->checkRevision($supplement, $revision, 'supplement');
            if ($supplement->unit !== $details['unit']
                && ($supplement->unit_locked || $supplement->scheduleWindows()->exists() || $supplement->intakes()->exists())) {
                throw ValidationException::withMessages(['draft.unit' => __('The unit is fixed after it is used in a schedule or intake.')]);
            }

            $supplement->forceFill($details);
            $windows = $this->plannedWindows($supplement);
            $slots = $this->snapshots($supplement, $input['slots'], $windows);
            $scheduleChanged = $slots !== $windows->map->snapshot()->all();
            if ($scheduleChanged) {
                $day = $supplement->localDate();
                $startsOn = $supplement->scheduleWindows()->exists() ? $day->addDay() : $day;
                $this->replaceFutureWindows($supplement, $slots, $startsOn->toDateString());
                if ($slots !== []) {
                    $supplement->unit_locked = true;
                }
            }
            if ($scheduleChanged || $supplement->isDirty()) {
                $supplement->revision++;
                $supplement->save();
            }

            return $supplement;
        }, attempts: 3);
    }

    public function changeStatus(User $user, int $id, int $revision, string $transition): void
    {
        DB::transaction(function () use ($user, $id, $revision, $transition): void {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $supplement = $owner->supplements()->lockForUpdate()->findOrFail($id);
            Gate::forUser($owner)->authorize('manageStatus', $supplement);
            $this->checkRevision($supplement, $revision, 'statusAction');

            $allowed = $supplement->archived_at !== null ? ['restore'] : ['pause', 'resume', 'archive'];
            if (! in_array($transition, $allowed, true)) {
                throw ValidationException::withMessages(['statusAction' => __('This supplement status change is unavailable.')]);
            }

            $now = now()->toImmutable();
            $day = $supplement->localDate($now);
            $today = $day->toDateString();
            $tomorrow = $day->addDay()->toDateString();

            if ($transition === 'archive') {
                $this->clearPendingWindows($supplement, $tomorrow);
                $supplement->scheduleWindows()->effectiveOn($today)->update([
                    'ends_on' => $today, 'archive_revision' => $revision + 1,
                ]);
                $supplement->forceFill(['archived_at' => $now, 'schedule_status_on' => null]);
            } elseif ($transition === 'restore') {
                $slots = $supplement->scheduleWindows()->where('archive_revision', $revision)->orderBy('id')->get()
                    ->map(fn (SupplementScheduleWindow $window): array => [
                        ...$window->snapshot(), 'supplement_name' => $supplement->name, 'paused' => false,
                    ])->all();
                $startsOn = $supplement->localDate($supplement->archived_at)->toDateString() === $today ? $tomorrow : $today;
                $this->startWindows($supplement, array_values($slots), $startsOn);
                $supplement->forceFill(['archived_at' => null, 'schedule_paused' => false, 'schedule_status_on' => null]);
            } else {
                $pause = $transition === 'pause';
                if ($supplement->schedule_paused === $pause) {
                    return;
                }

                $slots = $this->plannedWindows($supplement)
                    ->map(fn (SupplementScheduleWindow $window): array => [...$window->snapshot(), 'paused' => $pause])->all();
                $this->replaceFutureWindows($supplement, array_values($slots), $tomorrow);
                $supplement->forceFill([
                    'schedule_paused' => $pause,
                    'schedule_status_on' => $supplement->schedulePausedOn($day) === $pause ? null : $tomorrow,
                ]);
            }

            $supplement->revision++;
            $supplement->save();
        }, attempts: 3);
    }

    /** @return Collection<int, SupplementScheduleWindow> */
    private function plannedWindows(Supplement $supplement): Collection
    {
        return $supplement->scheduleWindows()->whereNull('ends_on')->orderBy('id')->get();
    }

    /**
     * @param  array<string, array{slot_key?: ?string, label: string, mode: string, weekdays?: array<int, bool|int|string>, amount: string|int|float}>  $input
     * @param  Collection<int, SupplementScheduleWindow>  $windows
     * @return list<PlanSlot>
     */
    private function snapshots(Supplement $supplement, array $input, Collection $windows): array
    {
        $ownedKeys = $windows->pluck('slot_key')->all();
        $slots = [];
        foreach ($input as $index => $slot) {
            $key = $slot['slot_key'] ?? null;
            if ($key !== null && ! in_array($key, $ownedKeys, true)) {
                throw ValidationException::withMessages(['draft.slots' => __('This schedule changed elsewhere. Reopen the supplement and try again.')]);
            }

            $weekdays = null;
            if ($slot['mode'] === 'weekdays') {
                $weekdays = array_keys(array_filter($slot['weekdays'] ?? []));
                if ($weekdays === []) {
                    throw ValidationException::withMessages(["draft.slots.$index.weekdays" => __('Select at least one weekday.')]);
                }
                sort($weekdays);
            }

            $slots[] = [
                'slot_key' => $key ?? (string) Str::uuid(), 'label' => trim($slot['label']), 'weekdays' => $weekdays,
                'amount' => $this->decimal($slot['amount']), 'supplement_name' => $supplement->name,
                'unit' => $supplement->unit, 'paused' => $supplement->schedule_paused,
            ];
        }

        return $slots;
    }

    /** @param list<PlanSlot> $slots */
    private function replaceFutureWindows(Supplement $supplement, array $slots, string $startsOn): void
    {
        $this->clearPendingWindows($supplement, $startsOn);
        $supplement->scheduleWindows()->effectiveOn($startsOn)->update(['ends_on' => $startsOn]);
        $this->startWindows($supplement, $slots, $startsOn);
    }

    private function clearPendingWindows(Supplement $supplement, string $from): void
    {
        $pending = $supplement->scheduleWindows()->whereNull('ends_on')->where('starts_on', '>=', $from);
        if ($supplement->intakes()->whereIn('schedule_window_id', (clone $pending)->select('id'))->exists()) {
            throw ValidationException::withMessages(['statusAction' => __('This pending schedule has intake records. Review it before changing the plan.')]);
        }
        $pending->delete();
    }

    /** @param list<PlanSlot> $slots */
    private function startWindows(Supplement $supplement, array $slots, string $startsOn): void
    {
        foreach ($slots as $slot) {
            $supplement->scheduleWindows()->forceCreate([...$slot, 'starts_on' => $startsOn]);
        }
    }

    private function checkRevision(Supplement $supplement, ?int $revision, string $field): void
    {
        if ($supplement->revision !== $revision) {
            throw ValidationException::withMessages([$field => __('This supplement changed elsewhere. Reopen it to review the latest version.')]);
        }
    }

    private function decimal(string|int|float $value): string
    {
        return (string) BigDecimal::of((string) $value)->toScale(3);
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array{name: string, unit: string, default_amount: string|int|float, slots: array<string, array{slot_key?: ?string, label: string, mode: string, weekdays?: array<int, bool|int|string>, amount: string|int|float}>}
     */
    private function validate(array $draft): array
    {
        $amount = ['bail', 'required', 'decimal:0,3', 'between:0.001,9999999.999'];

        return Validator::make(['draft' => $draft], [
            'draft' => ['required', 'array:name,unit,default_amount,slots'],
            'draft.name' => ['required', 'string', 'max:'.Supplement::NAME_LIMIT],
            'draft.unit' => ['required', 'string', Rule::in(array_keys(Supplement::UNITS))],
            'draft.default_amount' => $amount,
            'draft.slots' => ['present', 'array', 'max:'.SupplementScheduleWindow::LIMIT],
            'draft.slots.*' => ['required', 'array:slot_key,label,mode,weekdays,amount'],
            'draft.slots.*.slot_key' => ['nullable', 'uuid', 'distinct'],
            'draft.slots.*.label' => ['required', 'string', 'max:'.SupplementScheduleWindow::LABEL_LIMIT],
            'draft.slots.*.mode' => ['required', 'string', Rule::in(['daily', 'weekdays'])],
            'draft.slots.*.weekdays' => ['exclude_unless:draft.slots.*.mode,weekdays', 'array:1,2,3,4,5,6,7'],
            'draft.slots.*.weekdays.*' => ['boolean'],
            'draft.slots.*.amount' => $amount,
        ], attributes: [
            'draft.name' => __('Supplement name'), 'draft.unit' => __('Unit'), 'draft.default_amount' => __('Default amount'),
            'draft.slots' => __('Intake slots'), 'draft.slots.*.label' => __('Slot label'), 'draft.slots.*.mode' => __('Schedule'),
            'draft.slots.*.weekdays' => __('Weekdays'), 'draft.slots.*.amount' => __('Planned amount'),
        ])->validate()['draft'];
    }
}
