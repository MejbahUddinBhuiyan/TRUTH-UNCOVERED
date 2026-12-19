<?php

return [
    'enabled' => (bool) env('MAPTILER_ENABLED', false),

    'api_key' => (string) env('MAPTILER_API_KEY', ''),

    'public_key' => (string) env('VITE_MAPTILER_PUBLIC_KEY', env('MAPTILER_API_KEY', '')),

    'style' => (string) env('MAPTILER_STYLE', 'streets-v2'),

    'allowed_styles' => [
        'streets-v2',
        'dataviz',
        'basic-v2',
        'backdrop',
    ],

    'attribution' => '© MapTiler © OpenStreetMap contributors',

    'heatmap' => [
        'minimum_group_size' => 5,
        'cache_ttl_seconds' => 300,
        'intensity_reference_cap' => 50,
    ],

    'viewport' => [
        'center' => [23.6850, 90.3563],
        'zoom' => 7,
        'min_zoom' => 6,
        'max_zoom' => 13,
        'bounds' => [
            [20.34, 87.95],
            [26.75, 92.85],
        ],
    ],
];
