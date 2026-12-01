<?php

use App\Support\FeatureRegistry;

return [
    'features' => [
        FeatureRegistry::HEALTH_FITNESS => [
            'name' => 'Health & Fitness',
            'description' => 'Goals and body progress tracking are coming next.',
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
    ],
];
