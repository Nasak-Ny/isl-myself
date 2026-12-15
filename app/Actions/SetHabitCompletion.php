<?php

namespace App\Actions;

use App\Models\Habit;
use App\Models\User;
use App\Support\HabitCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class SetHabitCompletion
{
    public function save(User $user, int $habitId, string $date, int $scheduleId, int $revision, bool $checked): int
    {
        return $this->persist($user, $habitId, $date, $scheduleId, $revision, $checked);
    }

    public function correct(User $user, int $habitId, string $date, int $scheduleId, int $revision, bool $checked, int $habitRevision): int
    {
        Validator::make(['date' => $date], ['date' => ['required', 'date_format:Y-m-d']])->validate();

        return $this->persist($user, $habitId, $date, $scheduleId, $revision, $checked, $habitRevision);
    }

    private function persist(User $user, int $habitId, string $date, int $scheduleId, int $revision, bool $checked, ?int $habitRevision = null): int
    {
        return DB::transaction(function () use ($user, $habitId, $date, $scheduleId, $revision, $checked, $habitRevision): int {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $habit = $owner->habits()->lockForUpdate()->findOrFail($habitId);
            Gate::forUser($owner)->authorize('recordCompletion', $habit);

            $now = HabitCalendar::now();
            $this->authorizeDate($habit, $date, $scheduleId, $now, $habitRevision);

            $completion = $habit->completions()->where('local_date', $date)->lockForUpdate()->first();
            $currentRevision = $completion->revision ?? 0;
            if ($currentRevision !== $revision) {
                throw ValidationException::withMessages([
                    'checkIn' => __('This check-in changed elsewhere. Review the saved state and try again.'),
                ]);
            }
            if (($completion?->completed_at !== null) === $checked) {
                return $currentRevision;
            }

            $completion ??= $habit->completions()->make();
            $completion->forceFill([
                'local_date' => $date,
                'completed_at' => $checked ? $now : null,
                'revision' => $currentRevision + 1,
            ])->save();

            return $completion->revision;
        }, attempts: 3);
    }

    private function authorizeDate(Habit $habit, string $date, int $scheduleId, CarbonImmutable $now, ?int $habitRevision): void
    {
        $local = $now->setTimezone($habit->timezone);
        if ($habitRevision === null) {
            $schedule = $habit->scheduleWindows()->effectiveAt($now)->lockForUpdate()->find($scheduleId);
            if ($date === $local->toDateString() && $habit->status === 'active' && $schedule !== null && HabitCalendar::isEligible($schedule, $local)) {
                return;
            }

            throw ValidationException::withMessages(['checkIn' => __('The habit date or schedule changed. Review the refreshed checklist.')]);
        }

        $schedule = $habit->scheduleWindows()->lockForUpdate()->find($scheduleId);
        if ($habit->status === 'archived' || $habit->revision !== $habitRevision || ! HabitCalendar::allowsCorrectionDate($date, $local)
            || $schedule === null || ! HabitCalendar::coversDay($schedule, CarbonImmutable::parse($date, $habit->timezone), $now)) {
            throw ValidationException::withMessages(['checkIn' => __('This date or schedule can no longer be corrected. Reopen history to review it.')]);
        }
    }
}
