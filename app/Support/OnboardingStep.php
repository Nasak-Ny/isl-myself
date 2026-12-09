<?php

namespace App\Support;

use App\Models\User;

enum OnboardingStep: int
{
    case Welcome = 1;
    case Profile = 2;
    case Preferences = 3;
    case Summary = 4;
    case Modules = 5;
    case Goal = 6;
    case Measurements = 7;

    private const FLOW = [
        self::Welcome, self::Profile, self::Preferences, self::Modules, self::Goal, self::Measurements, self::Summary,
    ];

    /** @return list<self> */
    public static function flowFor(User $user): array
    {
        $visible = app(FeatureRegistry::class)->visibleTo($user);

        return array_values(array_filter(self::FLOW, fn (self $step): bool => match ($step) {
            self::Goal => isset($visible[FeatureRegistry::FITNESS_GOALS]),
            self::Measurements => isset($visible[FeatureRegistry::BODY_PROGRESS]),
            default => true,
        }));
    }

    /** @param list<self>|null $flow */
    public static function currentFor(User $user, ?array $flow = null): self
    {
        $flow ??= self::flowFor($user);
        $saved = self::from($user->currentOnboardingStep());
        $index = array_search($saved, self::FLOW, true) ?: 0;

        foreach (array_slice(self::FLOW, $index) as $step) {
            if (in_array($step, $flow, true)) {
                return $step;
            }
        }

        return self::Summary;
    }

    public function permitsRecording(User $user): bool
    {
        return in_array($this, [self::Goal, self::Measurements], true)
            && ! $user->hasCompletedOnboarding()
            && $user->hasAcknowledgedEligibility()
            && $user->can('manage-personal-settings')
            && self::currentFor($user) === $this;
    }
}
