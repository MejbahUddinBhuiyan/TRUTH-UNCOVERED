<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Centralized Civic Points & Badges Policy Configuration
    |--------------------------------------------------------------------------
    |
    | All point values and badge thresholds live here so controllers, views,
    | and JavaScript never duplicate or invent reward values.
    |
    */

    'points' => [
        'approved_follow_up' => 10,
        'approved_article' => 25,
    ],

    'leaderboard' => [
        'per_page' => 15,
        'cache_ttl_seconds' => 180,
        'min_display_name_length' => 2,
        'max_display_name_length' => 50,
    ],

    'badges' => [
        [
            'code' => 'first_contribution',
            'requirement_type' => 'approved_contributions',
            'threshold' => 1,
            'icon_key' => 'star',
            'color_token' => 'teal',
            'sort_order' => 1,
        ],
        [
            'code' => 'helpful_citizen',
            'requirement_type' => 'approved_follow_ups',
            'threshold' => 3,
            'icon_key' => 'helping_hand',
            'color_token' => 'emerald',
            'sort_order' => 2,
        ],
        [
            'code' => 'knowledge_contributor',
            'requirement_type' => 'approved_articles',
            'threshold' => 2,
            'icon_key' => 'open_book',
            'color_token' => 'blue',
            'sort_order' => 3,
        ],
        [
            'code' => 'community_supporter',
            'requirement_type' => 'civic_points',
            'threshold' => 50,
            'icon_key' => 'shield_heart',
            'color_token' => 'purple',
            'sort_order' => 4,
        ],
        [
            'code' => 'civic_champion',
            'requirement_type' => 'civic_points',
            'threshold' => 100,
            'icon_key' => 'medal',
            'color_token' => 'amber',
            'sort_order' => 5,
        ],
        [
            'code' => 'community_leader',
            'requirement_type' => 'civic_points',
            'threshold' => 250,
            'icon_key' => 'trophy',
            'color_token' => 'gold',
            'sort_order' => 6,
        ],
    ],
];
