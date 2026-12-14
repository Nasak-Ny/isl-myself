<?php

namespace App\Actions;

use App\Models\RecoveryEntry;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ManageRecoveryEntry
{
    public function validateDate(mixed $date): string
    {
        return Validator::make(['recoveryDate' => $date], [
            'recoveryDate' => ['bail', 'required', 'string', 'date_format:Y-m-d', 'after_or_equal:'.RecoveryEntry::EARLIEST_DATE],
        ], attributes: ['recoveryDate' => __('Recovery date')])->validate()['recoveryDate'];
    }

    /** @param array<string, mixed> $draft */
    public function save(User $user, string $date, array $draft, ?int $id, ?int $revision): void
    {
        $date = $this->validateDate($date);
        $values = $this->values($draft);

        try {
            DB::transaction(function () use ($user, $date, $values, $id, $revision): void {
                $owner = User::query()->lockForUpdate()->findOrFail($user->id);
                $gate = Gate::forUser($owner);
                $gate->authorize($id === null ? 'create' : 'viewAny', RecoveryEntry::class);
                $entry = $owner->recoveryEntries()->where('recovery_date', $date)->lockForUpdate()->first();

                if ($id === null) {
                    if ($entry !== null) {
                        throw $this->stale();
                    }
                    if ($date > $owner->preferences->localDate()->toDateString()) {
                        throw ValidationException::withMessages(['entry' => __('Choose today or an earlier date.')]);
                    }

                    $owner->recoveryEntries()->forceCreate(['recovery_date' => $date, ...$values]);

                    return;
                }

                if ($entry === null || $entry->id !== $id || $entry->revision !== $revision) {
                    throw $this->stale();
                }

                $gate->authorize('update', $entry);
                if ($entry->forceFill($values)->isDirty()) {
                    $entry->revision++;
                    $entry->save();
                }
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw $this->stale();
        }
    }

    public function remove(User $user, int $id, int $revision): void
    {
        DB::transaction(function () use ($user, $id, $revision): void {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $gate = Gate::forUser($owner);
            $gate->authorize('viewAny', RecoveryEntry::class);
            $entry = $owner->recoveryEntries()->lockForUpdate()->find($id);
            if ($entry === null || $entry->revision !== $revision) {
                throw $this->stale('removal');
            }

            $gate->authorize('delete', $entry);
            $entry->delete();
        }, attempts: 3);
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array{sleep_duration_seconds: ?int, sleep_quality: ?int, energy: ?int, muscle_soreness: ?int, notes: ?string}
     */
    private function values(array $draft): array
    {
        $draft = array_map(fn (mixed $value): mixed => is_string($value) && preg_match('/(*UCP)^\s*$/uD', $value) === 1 ? null : $value, $draft);
        if (is_string($draft['notes'] ?? null)) {
            $draft['notes'] = str_replace(["\r\n", "\r"], "\n", $draft['notes']);
        }
        $wholeNumber = ['bail', 'nullable', 'regex:/^[0-9]{1,2}$/D'];
        $rating = ['bail', 'nullable', 'regex:/^[1-5]$/D'];
        $validated = Validator::make(['draft' => $draft], [
            'draft' => ['present', 'array:hours,minutes,sleep_quality,energy,muscle_soreness,notes'],
            'draft.hours' => [...$wholeNumber, 'numeric', 'between:0,24'],
            'draft.minutes' => [...$wholeNumber, 'numeric', 'between:0,59'],
            'draft.sleep_quality' => $rating,
            'draft.energy' => $rating,
            'draft.muscle_soreness' => $rating,
            'draft.notes' => ['nullable', 'string', 'max:'.RecoveryEntry::NOTES_LIMIT],
        ], [
            'draft.hours.regex' => __('Enter a whole number of hours.'),
            'draft.minutes.regex' => __('Enter a whole number of minutes.'),
            'draft.sleep_quality.regex' => __('Choose a rating from 1 to 5.'),
            'draft.energy.regex' => __('Choose a rating from 1 to 5.'),
            'draft.muscle_soreness.regex' => __('Choose a rating from 1 to 5.'),
        ], [
            'draft' => __('Recovery check-in'), 'draft.hours' => __('Hours'), 'draft.minutes' => __('Minutes'),
            'draft.sleep_quality' => __('Sleep quality'), 'draft.energy' => __('Energy'),
            'draft.muscle_soreness' => __('Muscle soreness'), 'draft.notes' => __('Notes'),
        ])->validate()['draft'];

        $seconds = isset($validated['hours']) || isset($validated['minutes'])
            ? (int) ($validated['hours'] ?? 0) * 3600 + (int) ($validated['minutes'] ?? 0) * 60
            : null;
        if ($seconds !== null && $seconds > 86400) {
            throw ValidationException::withMessages(['draft.minutes' => __('Enter up to 24 hours of sleep.')]);
        }

        $values = [
            'sleep_duration_seconds' => $seconds,
            'sleep_quality' => isset($validated['sleep_quality']) ? (int) $validated['sleep_quality'] : null,
            'energy' => isset($validated['energy']) ? (int) $validated['energy'] : null,
            'muscle_soreness' => isset($validated['muscle_soreness']) ? (int) $validated['muscle_soreness'] : null,
            'notes' => $validated['notes'] ?? null,
        ];
        if (count(array_filter($values, fn (mixed $value): bool => $value !== null)) === 0) {
            throw ValidationException::withMessages(['entry' => __('Record sleep, a rating, or a note before saving.')]);
        }

        return $values;
    }

    private function stale(string $field = 'entry'): ValidationException
    {
        return ValidationException::withMessages([$field => __('This recovery check-in changed elsewhere. Reopen it to review the latest version.')]);
    }
}
