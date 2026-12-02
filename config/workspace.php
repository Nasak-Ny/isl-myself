<?php

use App\Support\FeatureRegistry;

return [
    'features' => [
        FeatureRegistry::HEALTH_FITNESS => [
            'name' => 'Health & Fitness',
            'description' => 'Manage your fitness profile, goals, and phases. Body progress tracking is coming next.',
            'icon' => 'heart',
            'available' => true,
            'default_visible' => true,
            'route' => 'fitness.index',
            'ability' => 'access-fitness',
        ],
        FeatureRegistry::FITNESS_PROFILE => [
            'name' => 'Fitness profile',
            'description' => 'Manage your optional fitness details.',
            'icon' => 'identification',
            'parent' => FeatureRegistry::HEALTH_FITNESS,
            'available' => true,
            'default_visible' => true,
            'route' => 'fitness.profile',
            'ability' => 'access-fitness',
        ],
        FeatureRegistry::FITNESS_GOALS => [
            'name' => 'Fitness goals',
            'description' => 'Manage your private fitness goals.',
            'icon' => 'flag',
            'parent' => FeatureRegistry::HEALTH_FITNESS,
            'available' => true,
            'default_visible' => true,
            'route' => 'fitness.goals',
            'ability' => 'access-fitness',
        ],
        FeatureRegistry::FITNESS_PHASES => [
            'name' => 'Fitness phases',
            'description' => 'Organize your fitness objectives into phases.',
            'icon' => 'rectangle-stack',
            'parent' => FeatureRegistry::HEALTH_FITNESS,
            'available' => true,
            'default_visible' => true,
            'route' => 'fitness.phases',
            'ability' => 'access-fitness',
        ],
    ],
];
