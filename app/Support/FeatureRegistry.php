<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type Feature array{name: string, description: string, icon: string, available: bool, default_visible: bool, parent?: string, route?: string, ability?: string}
 */
final class FeatureRegistry
{
    public const HEALTH_FITNESS = 'health_fitness';

    public const FITNESS_PROFILE = 'fitness_profile';

    public const FITNESS_GOALS = 'fitness_goals';

    public const FITNESS_PHASES = 'fitness_phases';

    public const BODY_PROGRESS = 'body_progress';

    public const EXERCISE_LIBRARY = 'exercise_library';

    public const WORKOUT_PROGRAMS = 'workout_programs';

    public const WORKOUTS = 'workouts';

    public const CARDIO = 'cardio';

    public const RECOVERY = 'recovery';

    public const SUPPLEMENTS = 'supplements';

    public const FOOD_LIBRARY = 'food_library';

    public const FOOD_DIARY = 'food_diary';

    public const DAILY_JOURNAL = 'daily_journal';

    public const HABITS = 'habits';

    /** @return array<string, Feature> */
    public function all(): array
    {
        return config('workspace.features');
    }

    /** @return array<string, Feature> */
    public function selectedFor(User $user): array
    {
        $overrides = $user->featurePreferences()->pluck('is_enabled', 'feature_key');

        return array_filter(
            $this->all(),
            fn (array $feature, string $key): bool => $feature['available'] && $overrides->get($key, $feature['default_visible']),
            ARRAY_FILTER_USE_BOTH,
        );

    }

    /** @return array<string, Feature> */
    public function visibleTo(User $user): array
    {
        $selected = $this->selectedFor($user);

        return array_filter($selected, fn (array $feature): bool => ! isset($feature['parent']) || isset($selected[$feature['parent']]));
    }

    public function setVisibility(User $user, string $key, bool $enabled): void
    {
        $feature = $this->all()[$key] ?? null;

        if ($feature === null) {
            throw ValidationException::withMessages(['feature_key' => __('Unknown workspace feature.')]);
        }

        if (! $feature['available']) {
            throw ValidationException::withMessages(['feature_key' => __('This workspace feature is currently unavailable.')]);
        }

        $preferences = $user->featurePreferences();

        if ($enabled === $feature['default_visible']) {
            $preferences->where('feature_key', $key)->delete();

            return;
        }

        $preferences->upsert(
            [['feature_key' => $key, 'is_enabled' => $enabled]],
            uniqueBy: ['user_id', 'feature_key'],
            update: ['is_enabled'],
        );
    }
}
