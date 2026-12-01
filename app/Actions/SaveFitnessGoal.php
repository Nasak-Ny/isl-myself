<?php

namespace App\Actions;

use App\Models\Goal;
use App\Models\User;
use App\Support\FeatureRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SaveFitnessGoal
{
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
    ): void {
        if (! isset(Goal::KINDS[$kind]) || (($kind === 'custom') !== ($target === null))) {
            throw ValidationException::withMessages(['kind' => __('Choose a supported goal type and its required target.')]);
        }

        DB::transaction(function () use ($user, $goalId, $kind, $startDate, $details, $target, $today): void {
            if ($goalId === null) {
                Gate::forUser($user)->authorize('create', Goal::class);

                $goal = $user->goals()->make($details);
                $goal->forceFill([
                    'domain_key' => FeatureRegistry::HEALTH_FITNESS,
                    'kind' => $kind,
                    'status' => 'active',
                    'start_date' => $startDate,
                ])->save();

                if ($target !== null) {
                    $goal->targets()->create([...$target, 'effective_from' => $startDate]);
                }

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

            $goal->fill($details)->save();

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

            if ($status === 'archived') {
                $goal->archived_at = now();
            }

            $goal->save();
        }, attempts: 3);
    }
}
