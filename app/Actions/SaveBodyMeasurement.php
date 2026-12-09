<?php

namespace App\Actions;

use App\Models\BodyMeasurement;
use App\Models\User;
use App\Models\UserPreference;
use App\Support\FitnessMeasurementUnits;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SaveBodyMeasurement
{
    /** @param array<string, string|null> $values */
    public function execute(
        User $user,
        string $date,
        string $system,
        array $values,
        ?string $notes,
        ?int $measurementId = null,
        ?string $snapshot = null,
    ): void {
        $this->save($user, $date, $system, $values, $notes, $measurementId, $snapshot, baseline: false);
    }

    /** @param array<string, string|null> $values */
    public function createDuringOnboarding(User $user, string $date, string $system, array $values): void
    {
        $this->save($user, $date, $system, $values, null, null, null, baseline: true);
    }

    /** @param array<string, string|null> $values */
    private function save(
        User $user,
        string $date,
        string $system,
        array $values,
        ?string $notes,
        ?int $measurementId,
        ?string $snapshot,
        bool $baseline,
    ): void {
        try {
            DB::transaction(function () use ($user, $date, $system, $values, $notes, $measurementId, $snapshot, $baseline): void {
                $owner = User::query()->lockForUpdate()->findOrFail($user->id);
                $gate = Gate::forUser($owner);
                if ($baseline) {
                    $gate->authorize('createDuringOnboarding', BodyMeasurement::class);

                    if ($owner->bodyMeasurements()->exists()) {
                        return;
                    }
                } else {
                    $gate->authorize('viewAny', BodyMeasurement::class);
                    if ($measurementId === null) {
                        $gate->authorize('create', BodyMeasurement::class);
                    }
                }
                $preferences = $owner->preferences()->lockForUpdate()->first() ?? new UserPreference;
                $measurement = $measurementId === null
                    ? $this->newRecord($owner, $date, $preferences)
                    : $this->existingRecord($owner, $measurementId, $date, $snapshot);

                if ($preferences->measurement_system !== $system) {
                    throw ValidationException::withMessages(['record' => __('Your measurement units changed. Reload the form before saving.')]);
                }

                $measurements = [];
                foreach ($values as $field => $value) {
                    $measurements[$field] = $value === null ? null : FitnessMeasurementUnits::forStorage(
                        $value, BodyMeasurement::quantity($field), $system, BodyMeasurement::bounds($field), 'values.'.$field,
                    );
                }

                $measurement->fill([...$measurements, 'notes' => $notes]);
                $stored = array_intersect_key($measurement->getAttributes(), BodyMeasurement::labels());
                if (array_filter($stored, fn (mixed $value): bool => $value !== null) === []) {
                    throw ValidationException::withMessages(['values' => __('Enter at least one measurement.')]);
                }

                $measurement->save();
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            if ($measurementId !== null) {
                throw $exception;
            }

            throw $this->duplicateDate();
        }
    }

    private function newRecord(User $owner, string $date, UserPreference $preferences): BodyMeasurement
    {
        if ($owner->bodyMeasurements()->onDate($date)->exists()) {
            throw $this->duplicateDate();
        }

        if ($date > $preferences->localDate()->toDateString()) {
            throw ValidationException::withMessages(['measurementDate' => __('The measurement date cannot be in the future.')]);
        }

        return $owner->bodyMeasurements()->make()->forceFill(['measurement_date' => $date]);
    }

    private function existingRecord(User $owner, int $measurementId, string $date, ?string $snapshot): BodyMeasurement
    {
        $measurement = $owner->bodyMeasurements()->findOrFail($measurementId);
        Gate::forUser($owner)->authorize('update', $measurement);

        if ($measurement->snapshot() !== $snapshot) {
            throw ValidationException::withMessages(['record' => __('This record was updated elsewhere. Reload the saved entry before editing.')]);
        }

        if ($measurement->measurement_date->toDateString() !== $date) {
            throw ValidationException::withMessages(['measurementDate' => __('A saved measurement date cannot be changed here.')]);
        }

        return $measurement;
    }

    private function duplicateDate(): ValidationException
    {
        return ValidationException::withMessages(['record' => __('A record already exists for this date. Reload the saved entry before editing.')]);
    }
}
