<?php

namespace App\Actions;

use App\Models\User;
use App\Support\HabitCalendar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class SetHabitCompletion
{
    public function save(User $user, int $habitId, string $date, int $scheduleId, int $revision, bool $checked): int
    {
        return DB::transaction(function () use ($user, $habitId, $date, $scheduleId, $revision, $checked): int {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $habit = $owner->habits()->lockForUpdate()->findOrFail($habitId);
            Gate::forUser($owner)->authorize('recordCompletion', $habit);

            $now = HabitCalendar::now();
            $local = $now->setTimezone($habit->timezone);
            $schedule = $habit->scheduleWindows()->effectiveAt($now)->lockForUpdate()->first();
            if ($date !== $local->toDateString() || $habit->status !== 'active' || $schedule === null || $schedule->id !== $scheduleId
                || ! HabitCalendar::isEligible($schedule, $local)) {
                throw ValidationException::withMessages([
                    'checkIn' => __('The habit date or schedule changed. Review the refreshed checklist.'),
                ]);
            }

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
}
