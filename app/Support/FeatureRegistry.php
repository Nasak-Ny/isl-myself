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

    /** @return array<string, Feature> */
    public function all(): array
    {
        return config('workspace.features');
    }

    /** @return array<string, Feature> */
    public function visibleTo(User $user): array
    {
        $overrides = $user->featurePreferences()->pluck('is_enabled', 'feature_key');
        $visible = array_filter(
            $this->all(),
            fn (array $feature, string $key): bool => $feature['available'] && $overrides->get($key, $feature['default_visible']),
            ARRAY_FILTER_USE_BOTH,
        );

        return array_filter($visible, fn (array $feature): bool => ! isset($feature['parent']) || isset($visible[$feature['parent']]));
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
