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
        return $this->writePlanned($user, $supplementId, $windowId, $date, $revision, $this->amount($input), historical: false);
    }

    public function correctPlanned(User $user, int $supplementId, int $windowId, string $date, int $revision, mixed $input): SupplementIntake
    {
        return $this->writePlanned($user, $supplementId, $windowId, $date, $revision, $this->amount($input), historical: true);
    }

    private function writePlanned(User $user, int $supplementId, int $windowId, string $date, int $revision, string $amount, bool $historical): SupplementIntake
    {
        return $this->write($user, $supplementId, function (Supplement $supplement, CarbonImmutable $now) use ($windowId, $date, $revision, $amount, $historical): SupplementIntake {
            $day = $this->checkDate($supplement, $now, $date, $historical);
            $window = $supplement->scheduleWindows()->lockForUpdate()->findOrFail($windowId);
            if (! $window->isEligibleOn($day)) {
                $this->scheduleChanged($historical);
            }

            $intake = $supplement->intakes()->where('slot_key', $window->slot_key)->where('local_date', $date)->lockForUpdate()->first();
            if (($intake->revision ?? 0) !== $revision || ($intake !== null && $intake->schedule_window_id !== $windowId)) {
                $this->intakeChanged();
            }

            if ($intake?->recorded_at !== null) {
                if (! $historical) {
                    $this->intakeChanged();
                }

                return $this->updateAmount($intake, $amount);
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
        return $this->clear($user, $supplementId, $intakeId, $date, $revision, historical: false);
    }

    public function undoCorrection(User $user, int $supplementId, int $intakeId, string $date, int $revision): SupplementIntake
    {
        return $this->clear($user, $supplementId, $intakeId, $date, $revision, historical: true);
    }

    public function correctUnplanned(User $user, int $supplementId, int $intakeId, string $date, int $revision, mixed $input): SupplementIntake
    {
        $amount = $this->amount($input);

        return $this->write($user, $supplementId, function (Supplement $supplement, CarbonImmutable $now) use ($intakeId, $date, $revision, $amount): SupplementIntake {
            $this->checkDate($supplement, $now, $date, historical: true);
            $intake = $this->lockedIntake($supplement, $intakeId, $date, $revision);
            abort_unless($intake->schedule_window_id === null, 404);

            return $this->updateAmount($intake, $amount);
        });
    }

    private function clear(User $user, int $supplementId, int $intakeId, string $date, int $revision, bool $historical): SupplementIntake
    {
        return $this->write($user, $supplementId, function (Supplement $supplement, CarbonImmutable $now) use ($intakeId, $date, $revision, $historical): SupplementIntake {
            $day = $this->checkDate($supplement, $now, $date, $historical);
            $intake = $this->lockedIntake($supplement, $intakeId, $date, $revision);
            if ($intake->schedule_window_id !== null) {
                $window = $supplement->scheduleWindows()->lockForUpdate()->findOrFail($intake->schedule_window_id);
                if (! $window->isEligibleOn($day)) {
                    $this->scheduleChanged($historical);
                }
            }
            $intake->forceFill(['amount' => null, 'recorded_at' => null, 'revision' => $intake->revision + 1])->save();

            return $intake;
        });
    }

    private function lockedIntake(Supplement $supplement, int $id, string $date, int $revision): SupplementIntake
    {
        $intake = $supplement->intakes()->where('local_date', $date)->lockForUpdate()->findOrFail($id);
        if ($intake->revision !== $revision || $intake->recorded_at === null) {
            $this->intakeChanged();
        }

        return $intake;
    }

    private function updateAmount(SupplementIntake $intake, string $amount): SupplementIntake
    {
        if ($intake->amount !== $amount) {
            $intake->forceFill(['amount' => $amount, 'revision' => $intake->revision + 1])->save();
        }

        return $intake;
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

    private function checkDate(Supplement $supplement, CarbonImmutable $now, string $date, bool $historical = false): CarbonImmutable
    {
        $day = $supplement->localDate($now);
        if ($historical) {
            $valid = Validator::make(['date' => $date], ['date' => ['required', 'date_format:Y-m-d']])->passes();
            if (! $valid || ! Supplement::allowsCorrectionDate($date, $day)) {
                $this->scheduleChanged(historical: true);
            }

            return CarbonImmutable::parse($date, $supplement->timezone);
        }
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

    private function scheduleChanged(bool $historical = false): never
    {
        throw ValidationException::withMessages(['intake' => $historical
            ? __('This intake date or schedule is no longer eligible for correction.')
            : __('The supplement date or schedule changed. Review today’s checklist.')]);
    }

    private function intakeChanged(): never
    {
        throw ValidationException::withMessages(['intake' => __('This intake changed elsewhere. Reopen the record and try again.')]);
    }
}
