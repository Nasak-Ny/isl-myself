<?php

namespace App\Actions;

use App\Models\Goal;
use App\Models\User;
use App\Models\UserPreference;
use App\Support\FeatureRegistry;
use App\Support\RecurringGoalCalendar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SaveFitnessGoal
{
    public function __construct(private ManageRecurringGoal $recurringGoals) {}

    /**
     * @param  array{title: string, notes: ?string, target_date: ?string}  $details
     * @param  array{comparison: string, target_value: string, target_upper_value: ?string}|null  $target
     */
    public function execute(
        User $user,
        ?int $goalId,
        string $kind,
        string $startDate,
        array $details,
        ?array $target,
        string $today,
        string $frequency = 'once',
        ?int $scheduleVersion = null,
    ): void {
        $this->ensureSupportedKind($kind, $target);

        $recurring = $frequency !== 'once';
        if ($recurring && ($kind !== 'custom' || ! isset(RecurringGoalCalendar::FREQUENCIES[$frequency]))) {
            throw ValidationException::withMessages(['frequency' => __('Choose a supported repeat schedule for a custom goal.')]);
        }

        DB::transaction(function () use ($user, $goalId, $kind, $startDate, $details, $target, $today, $recurring, $frequency, $scheduleVersion): void {
            if ($recurring) {
                $details['target_date'] = null;
            }

            if ($goalId === null) {
                Gate::forUser($user)->authorize('create', Goal::class);
                $this->create($user, $kind, $startDate, $details, $target, $frequency);

                return;
            }

            $goal = $user->goals()->fitness()->lockForUpdate()->findOrFail($goalId);
            Gate::forUser($user)->authorize('update', $goal);

            if (! $goal->isEditable()) {
                throw ValidationException::withMessages(['goal' => __('Only active and paused goals can be edited.')]);
            }

            if ($goal->kind !== $kind) {
                throw ValidationException::withMessages(['kind' => __('The goal type is fixed after creation.')]);
            }

            if (($goal->recurrence_timezone !== null) !== $recurring) {
                throw ValidationException::withMessages(['frequency' => __('A goal stays one time or recurring after creation.')]);
            }

            $goal->fill($details)->save();

            if ($recurring) {
                $this->recurringGoals->changeFrequency($goal, $frequency, $scheduleVersion);
            }

            if ($target === null) {
                return;
            }

            $start = $goal->start_date->toDateString();
            $current = $goal->targetOn(max($start, $today));

            if ($current !== null && $current->comparison === $target['comparison']
                && $current->target_value === $target['target_value']
                && $current->target_upper_value === $target['target_upper_value']) {
                return;
            }

            if ($today < $start) {
                throw ValidationException::withMessages(['targetValue' => __('The target can be revised from the start date onward.')]);
            }

            $goal->targets()->create([...$target, 'effective_from' => $today]);
        }, attempts: 3);
    }

    /** @param array{comparison: string, target_value: string, target_upper_value: ?string}|null $target */
    public function createDuringOnboarding(User $user, string $kind, string $title, string $system, ?array $target): void
    {
        $this->ensureSupportedKind($kind, $target);

        DB::transaction(function () use ($user, $kind, $title, $system, $target): void {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            Gate::forUser($owner)->authorize('createDuringOnboarding', Goal::class);

            if ($owner->goals()->fitness()->exists()) {
                return;
            }

            $preferences = $owner->preferences()->lockForUpdate()->first() ?? new UserPreference;
            if ($target !== null && $preferences->measurement_system !== $system) {
                throw ValidationException::withMessages(['goal' => __('Your measurement units changed. Reload this page before saving.')]);
            }

            $this->create($owner, $kind, $preferences->localDate()->toDateString(), [
                'title' => $title,
                'notes' => null,
                'target_date' => null,
            ], $target, 'once');
        }, attempts: 3);
    }

    /** @param array{comparison: string, target_value: string, target_upper_value: ?string}|null $target */
    private function ensureSupportedKind(string $kind, ?array $target): void
    {
        if (! isset(Goal::KINDS[$kind]) || (($kind === 'custom') !== ($target === null))) {
            throw ValidationException::withMessages(['kind' => __('Choose a supported goal type and its required target.')]);
        }
    }

    /**
     * @param  array{title: string, notes: ?string, target_date: ?string}  $details
     * @param  array{comparison: string, target_value: string, target_upper_value: ?string}|null  $target
     */
    private function create(User $user, string $kind, string $startDate, array $details, ?array $target, string $frequency): void
    {
        $now = RecurringGoalCalendar::now();
        $timezone = $frequency === 'once' ? null : $user->preferences->timezone;
        $goal = $user->goals()->make($details);
        $goal->forceFill([
            'domain_key' => FeatureRegistry::HEALTH_FITNESS,
            'kind' => $kind,
            'status' => 'active',
            'start_date' => $timezone === null ? $startDate : $now->setTimezone($timezone)->toDateString(),
            'recurrence_timezone' => $timezone,
        ])->save();

        if ($target !== null) {
            $goal->targets()->create([...$target, 'effective_from' => $startDate]);
        }

        if ($timezone !== null) {
            $goal->scheduleWindows()->create(['frequency' => $frequency, 'paused' => false, 'starts_at' => $now]);
        }
    }

    public function transition(User $user, int $goalId, string $status): void
    {
        DB::transaction(function () use ($user, $goalId, $status): void {
            $goal = $user->goals()->fitness()->lockForUpdate()->findOrFail($goalId);
            Gate::forUser($user)->authorize('update', $goal);

            if ($goal->status === $status) {
                return;
            }

            if (! in_array($status, $goal->allowedTransitions(), true)) {
                throw ValidationException::withMessages(['lifecycle' => __('This goal cannot move to that status.')]);
            }

            $goal->status = $status;

            if ($status === 'completed') {
                $goal->completed_at = now();
            }

            if ($goal->recurrence_timezone !== null) {
                $now = RecurringGoalCalendar::now();
                $this->recurringGoals->changeStatus($goal, $status, $now);
            }

            if ($status === 'archived') {
                $goal->archived_at = $now ?? now();
            }

            $goal->save();
        }, attempts: 3);
    }
}
