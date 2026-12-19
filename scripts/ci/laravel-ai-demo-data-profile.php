<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;

return [
    'name' => 'madruga-ai-demo-data-ci',
    'context' => 'Disposable CI integration test for fictitious Madruga Distro catalogue data.',
    'models' => [
        Category::class => [
            'count' => 1,
            'fields' => [
                'name' => [
                    'type' => 'string',
                    'description' => 'A short fictitious category name for a Brazilian distributor.',
                    'max_length' => 80,
                ],
            ],
            'fixed' => [],
            'factory_states' => [],
            'relationships' => [],
        ],

        Supplier::class => [
            'count' => 1,
            'fields' => [
                'name' => [
                    'type' => 'string',
                    'description' => 'A fictitious supplier company name.',
                    'max_length' => 120,
                ],
            ],
            'fixed' => [],
            'factory_states' => [],
            'relationships' => [],
        ],

        Product::class => [
            'count' => 3,
            'fields' => [
                'name' => [
                    'type' => 'string',
                    'description' => 'A fictitious product name suitable for a Brazilian distributor catalogue.',
                    'max_length' => 160,
                ],
                'sale_price' => [
                    'type' => 'number',
                    'description' => 'A plausible fictitious sale price in Brazilian reais.',
                    'minimum' => 1,
                    'maximum' => 250,
                ],
            ],
            'fixed' => [],
            'factory_states' => [],
            'relationships' => [
                'category' => [
                    'type' => 'belongs_to',
                    'model' => Category::class,
                    'strategy' => 'generated',
                    'required' => true,
                ],
            ],
        ],
    ],
];
