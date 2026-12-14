<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Routing\Exceptions\UrlGenerationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * @phpstan-import-type Feature from FeatureRegistry
 *
 * @phpstan-type ModuleLink array{name: string, icon: string, route: string, url: string}
 * @phpstan-type Domain array{name: string, description: string, icon: string, link: ModuleLink|null, modules: list<ModuleLink>}
 */
final class WorkspaceNavigation
{
    public const WORKSPACE_FEATURES = [FeatureRegistry::DAILY_JOURNAL, FeatureRegistry::HABITS];

    public function __construct(private FeatureRegistry $registry) {}

    /** @return array<string, Domain> */
    public function domainsFor(User $user): array
    {
        if (Gate::forUser($user)->denies('manage-personal-settings')) {
            return [];
        }

        $features = $this->registry->visibleTo($user);
        $domains = [];

        foreach ($features as $key => $feature) {
            if (! isset($feature['parent'])) {
                $domains[$key] = [
                    'name' => $feature['name'],
                    'description' => $feature['description'],
                    'icon' => $feature['icon'],
                    'link' => $this->linkFor($user, $feature),
                    'modules' => [],
                ];
            }
        }

        foreach ($features as $feature) {
            if (isset($feature['parent'], $domains[$feature['parent']]) && ($link = $this->linkFor($user, $feature)) !== null) {
                $domains[$feature['parent']]['modules'][] = $link;
            }
        }

        return $domains;
    }

    /**
     * @param  Feature  $feature
     * @return ModuleLink|null
     */
    private function linkFor(User $user, array $feature): ?array
    {
        if (! isset($feature['route'], $feature['ability']) || ! $user->hasCompletedOnboarding()) {
            return null;
        }

        $route = Route::getRoutes()->getByName($feature['route']);

        if ($route === null || ! in_array('GET', $route->methods(), true) || Gate::forUser($user)->denies($feature['ability'])) {
            return null;
        }

        try {
            $url = route($feature['route']);
        } catch (UrlGenerationException) {
            return null;
        }

        return ['name' => $feature['name'], 'icon' => $feature['icon'], 'route' => $feature['route'], 'url' => $url];
    }
}
