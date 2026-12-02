<?php

namespace App\Actions;

use App\Models\FitnessPhase;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ManageFitnessPhase
{
    /** @param array{type: string, title: string, notes: ?string} $details */
    public function start(User $user, string $startDate, array $details): void
    {
        $this->withAccountLock($user, function (User $owner) use ($startDate, $details): void {
            Gate::forUser($owner)->authorize('create', FitnessPhase::class);

            if ($owner->fitnessPhases()->active()->exists()) {
                throw ValidationException::withMessages(['phase' => __('End your current phase before starting another.')]);
            }

            if ($startDate > $owner->preferences->localDate()->toDateString()) {
                throw ValidationException::withMessages(['startDate' => __('The start date cannot be in the future.')]);
            }

            $overlaps = $owner->fitnessPhases()->where('end_date', '>', $startDate)
                ->whereColumn('start_date', '<', 'end_date')->exists();

            if ($overlaps) {
                throw ValidationException::withMessages(['startDate' => __('The start date overlaps a previous fitness phase.')]);
            }

            $owner->fitnessPhases()->make($details)->forceFill(['start_date' => $startDate])->save();
        });
    }

    /** @param array{type: string, title: string, notes: ?string} $details */
    public function update(User $user, int $phaseId, array $details): void
    {
        $this->withAccountLock($user, function (User $owner) use ($phaseId, $details): void {
            $this->phaseFor($owner, $phaseId, 'update')->update($details);
        });
    }

    public function end(User $user, int $phaseId, string $endDate): void
    {
        $this->withAccountLock($user, function (User $owner) use ($phaseId, $endDate): void {
            $phase = $this->phaseFor($owner, $phaseId, 'view');

            if (! $phase->isActive()) {
                return;
            }

            if ($endDate < $phase->start_date->toDateString()) {
                throw ValidationException::withMessages(['endDate' => __('The end date must be on or after the start date.')]);
            }

            if ($endDate > $owner->preferences->localDate()->toDateString()) {
                throw ValidationException::withMessages(['endDate' => __('The end date cannot be in the future.')]);
            }

            $phase->forceFill(['end_date' => $endDate, 'ended_at' => now()])->save();
        });
    }

    public function updateGoal(User $user, int $phaseId, int $goalId, bool $linked): void
    {
        $this->withAccountLock($user, function (User $owner) use ($phaseId, $goalId, $linked): void {
            $phase = $this->phaseFor($owner, $phaseId, 'update');
            $goal = $owner->goals()->fitness()->lockForUpdate()->findOrFail($goalId);
            Gate::forUser($owner)->authorize('view', $goal);

            if (! $linked) {
                $phase->goals()->detach($goal->id);

                return;
            }

            if (! $goal->isEditable()) {
                throw ValidationException::withMessages(['goalAssociation' => __('Only active or paused fitness goals can be linked.')]);
            }

            $phase->goals()->syncWithoutDetaching([$goal->id]);
        });
    }

    private function phaseFor(User $owner, int $phaseId, string $ability): FitnessPhase
    {
        $phase = $owner->fitnessPhases()->findOrFail($phaseId);
        Gate::forUser($owner)->authorize($ability, $phase);

        return $phase;
    }

    /** @param Closure(User): void $operation */
    private function withAccountLock(User $user, Closure $operation): void
    {
        DB::transaction(function () use ($user, $operation): void {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $operation($owner);
        }, attempts: 3);
    }
}
