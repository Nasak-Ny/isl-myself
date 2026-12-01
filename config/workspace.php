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
    ],
];
