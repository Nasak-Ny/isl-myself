<?php

namespace App\Actions;

use App\Models\BodyMeasurement;
use App\Models\User;
use App\Models\UserPreference;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ManageBodyMeasurement
{
    public function correctDate(User $user, int $id, string $snapshot, mixed $date): bool
    {
        $validated = Validator::make(
            ['correctedDate' => $date],
            ['correctedDate' => BodyMeasurement::dateRules()],
            attributes: ['correctedDate' => __('Corrected date')],
        )->validate();

        $date = $validated['correctedDate'];

        try {
            return DB::transaction(function () use ($user, $id, $snapshot, $date): bool {
                $owner = User::query()->lockForUpdate()->findOrFail($user->id);
                $measurement = $this->confirmedRecord($owner, $id, $snapshot, 'correctDate');
                if ($measurement->measurement_date->toDateString() === $date) {
                    return false;
                }

                $preferences = $owner->preferences()->lockForUpdate()->first() ?? new UserPreference;
                if ($date > $preferences->localDate()->toDateString()) {
                    throw ValidationException::withMessages(['correctedDate' => __('The measurement date cannot be in the future.')]);
                }

                if ($owner->bodyMeasurements()->onDate($date)->exists()) {
                    throw $this->occupiedDate();
                }

                $measurement->forceFill(['measurement_date' => $date])->save();

                return true;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw $this->occupiedDate();
        }
    }

    public function delete(User $user, int $id, string $snapshot): void
    {
        DB::transaction(function () use ($user, $id, $snapshot): void {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $this->confirmedRecord($owner, $id, $snapshot, 'delete')->delete();
        }, attempts: 3);
    }

    private function confirmedRecord(User $owner, int $id, string $snapshot, string $ability): BodyMeasurement
    {
        Gate::forUser($owner)->authorize('viewAny', BodyMeasurement::class);
        $measurement = $owner->bodyMeasurements()->findOrFail($id);
        Gate::forUser($owner)->authorize($ability, $measurement);

        if ($measurement->snapshot() !== $snapshot) {
            throw ValidationException::withMessages(['record' => __('This record changed elsewhere. Close this dialog and select the record again.')]);
        }

        return $measurement;
    }

    private function occupiedDate(): ValidationException
    {
        return ValidationException::withMessages(['correctedDate' => __('A measurement record already exists on this date. Choose a different date.')]);
    }
}
