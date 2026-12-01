<?php

use App\Support\FeatureRegistry;

return [
    'features' => [
        FeatureRegistry::HEALTH_FITNESS => [
            'name' => 'Health & Fitness',
            'description' => 'Fitness tracking features are under development.',
            'icon' => 'heart',
            'available' => true,
            'default_visible' => true,
        ],
    ],
];
