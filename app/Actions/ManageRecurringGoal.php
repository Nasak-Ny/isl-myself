<?php

namespace App\Actions;

use App\Models\Goal;
use App\Models\User;
use App\Support\RecurringGoalCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ManageRecurringGoal
{
    public function changeFrequency(Goal $goal, string $frequency, ?int $expectedVersion): void
    {
        $now = RecurringGoalCalendar::now();
        $windows = $goal->scheduleWindows()->remainingAt($now)->oldest('starts_at')->oldest('id')->get();
        if ((int) $windows->max('id') !== $expectedVersion) {
            throw ValidationException::withMessages(['frequency' => __('The schedule changed. Reopen this goal before editing.')]);
        }

        $current = $windows->firstOrFail();
        $pending = $windows->get(1);

        if ($frequency === ($pending ?? $current)->frequency) {
            return;
        }

        $pending?->delete();
        if ($frequency === $current->frequency) {
            $current->update(['ends_at' => null]);

            return;
        }

        $boundary = RecurringGoalCalendar::nextMonday($now->setTimezone($goal->recurrence_timezone))->setTimezone($now->timezone);
        $current->update(['ends_at' => $boundary]);
        $goal->scheduleWindows()->create(['frequency' => $frequency, 'paused' => $current->paused, 'starts_at' => $boundary]);
    }

    public function changeStatus(Goal $goal, string $status, CarbonImmutable $now): void
    {
        $current = $goal->scheduleWindows()->effectiveAt($now)->sole();
        $end = $current->ends_at;
        $current->update(['ends_at' => $now]);
        $scheduled = $goal->scheduleWindows()->where('starts_at', '>', $now);

        if ($status === 'archived') {
            $scheduled->delete();

            return;
        }

        $paused = $status === 'paused';
        $scheduled->update(['paused' => $paused]);
        $goal->scheduleWindows()->create(['frequency' => $current->frequency, 'paused' => $paused, 'starts_at' => $now, 'ends_at' => $end]);
    }

    public function checkIn(User $user, int $goalId, int $windowId, string $periodStart, int $revision, bool $complete): void
    {
        DB::transaction(function () use ($user, $goalId, $windowId, $periodStart, $revision, $complete): void {
            $goal = $user->goals()->fitness()->lockForUpdate()->findOrFail($goalId);
            Gate::forUser($user)->authorize('update', $goal);
            abort_if($goal->recurrence_timezone === null, 404);

            $now = RecurringGoalCalendar::now();
            $window = $goal->scheduleWindows()->effectiveAt($now)->first();
            if ($goal->status !== 'active' || $window === null || $window->paused || $window->id !== $windowId) {
                $this->staleCheckIn();
            }

            $period = RecurringGoalCalendar::period($now->setTimezone($goal->recurrence_timezone), $window->frequency);
            $record = $goal->periodCompletions()->where('period_start', $period['start']->toDateString())->first();
            if ($period['start']->toDateString() !== $periodStart || ($record->revision ?? 0) !== $revision
                || ($record?->completed_at !== null) === $complete) {
                $this->staleCheckIn();
            }

            $record ??= $goal->periodCompletions()->make([
                'period_start' => $periodStart, 'period_end' => $period['end']->toDateString(),
            ]);
            $record->fill(['completed_at' => $complete ? $now : null, 'revision' => $revision + 1])->save();
        }, attempts: 3);
    }

    private function staleCheckIn(): never
    {
        throw ValidationException::withMessages(['checkIn' => __('This check-in changed. Review the current period and try again.')]);
    }
}
