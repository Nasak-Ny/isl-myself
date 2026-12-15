<?php

namespace App\Actions;

use App\Models\Supplement;
use App\Models\SupplementIntake;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RecordSupplementIntake
{
    public function logPlanned(User $user, int $supplementId, int $windowId, string $date, int $revision, mixed $input): SupplementIntake
    {
        $amount = $this->amount($input);

        return $this->write($user, $supplementId, function (Supplement $supplement, CarbonImmutable $now) use ($windowId, $date, $revision, $amount): SupplementIntake {
            $day = $this->checkDate($supplement, $now, $date);
            $window = $supplement->scheduleWindows()->lockForUpdate()->findOrFail($windowId);
            if (! $window->isEligibleOn($day)) {
                $this->scheduleChanged();
            }

            $intake = $supplement->intakes()->where('slot_key', $window->slot_key)->where('local_date', $date)->lockForUpdate()->first();
            if (($intake->revision ?? 0) !== $revision
                || ($intake !== null && ($intake->recorded_at !== null || $intake->schedule_window_id !== $windowId))) {
                $this->intakeChanged();
            }

            $intake ??= $supplement->intakes()->make()->forceFill([
                'local_date' => $date, 'schedule_window_id' => $window->id, 'slot_key' => $window->slot_key,
                'creation_token' => (string) Str::uuid(), 'supplement_name' => $window->supplement_name, 'unit' => $window->unit,
            ]);

            return $this->record($supplement, $intake, $amount, $now);
        });
    }

    public function logUnplanned(User $user, int $supplementId, string $date, int $supplementRevision, string $token, mixed $input): SupplementIntake
    {
        $amount = $this->amount($input);
        Validator::make(['token' => $token], ['token' => ['required', 'uuid']])->validate();

        return $this->write($user, $supplementId, function (Supplement $supplement, CarbonImmutable $now) use ($date, $supplementRevision, $token, $amount): SupplementIntake {
            $existing = $supplement->intakes()->where('creation_token', $token)->lockForUpdate()->first();
            if ($existing !== null) {
                if ($existing->schedule_window_id !== null || $existing->recorded_at === null
                    || $existing->local_date->toDateString() !== $date || $existing->amount !== $amount) {
                    $this->intakeChanged();
                }

                return $existing;
            }

            $this->checkDate($supplement, $now, $date);
            if ($supplement->revision !== $supplementRevision) {
                $this->scheduleChanged();
            }

            $intake = $supplement->intakes()->make()->forceFill([
                'local_date' => $date, 'creation_token' => $token, 'supplement_name' => $supplement->name, 'unit' => $supplement->unit,
            ]);

            return $this->record($supplement, $intake, $amount, $now);
        });
    }

    public function undo(User $user, int $supplementId, int $intakeId, string $date, int $revision): SupplementIntake
    {
        return $this->write($user, $supplementId, function (Supplement $supplement, CarbonImmutable $now) use ($intakeId, $date, $revision): SupplementIntake {
            $day = $this->checkDate($supplement, $now, $date);
            $intake = $supplement->intakes()->where('local_date', $date)->lockForUpdate()->findOrFail($intakeId);
            if ($intake->revision !== $revision || $intake->recorded_at === null) {
                $this->intakeChanged();
            }
            if ($intake->schedule_window_id !== null) {
                $window = $supplement->scheduleWindows()->lockForUpdate()->findOrFail($intake->schedule_window_id);
                if (! $window->isEligibleOn($day)) {
                    $this->scheduleChanged();
                }
            }
            $intake->forceFill(['amount' => null, 'recorded_at' => null, 'revision' => $intake->revision + 1])->save();

            return $intake;
        });
    }

    /** @param Closure(Supplement, CarbonImmutable): SupplementIntake $action */
    private function write(User $user, int $id, Closure $action): SupplementIntake
    {
        return DB::transaction(function () use ($user, $id, $action): SupplementIntake {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $supplement = $owner->supplements()->lockForUpdate()->findOrFail($id);
            Gate::forUser($owner)->authorize('recordIntake', $supplement);

            return $action($supplement, now()->toImmutable());
        }, attempts: 3);
    }

    private function checkDate(Supplement $supplement, CarbonImmutable $now, string $date): CarbonImmutable
    {
        $day = $supplement->localDate($now);
        if ($day->toDateString() !== $date) {
            $this->scheduleChanged();
        }

        return $day;
    }

    private function record(Supplement $supplement, SupplementIntake $intake, string $amount, CarbonImmutable $now): SupplementIntake
    {
        $intake->forceFill(['amount' => $amount, 'recorded_at' => $now, 'revision' => $intake->revision + 1])->save();
        if (! $supplement->unit_locked) {
            $supplement->forceFill(['unit_locked' => true])->save();
        }

        return $intake;
    }

    private function amount(mixed $input): string
    {
        $value = Validator::make(['draft' => ['amount' => $input]], ['draft.amount' => Supplement::AMOUNT_RULES],
            attributes: ['draft.amount' => __('Amount taken')])->validate()['draft']['amount'];

        return (string) BigDecimal::of((string) $value)->toScale(3);
    }

    private function scheduleChanged(): never
    {
        throw ValidationException::withMessages(['intake' => __('The supplement date or schedule changed. Review today’s checklist.')]);
    }

    private function intakeChanged(): never
    {
        throw ValidationException::withMessages(['intake' => __('This intake changed elsewhere. Review today’s checklist.')]);
    }
}
