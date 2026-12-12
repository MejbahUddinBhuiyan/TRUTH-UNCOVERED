<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Queue Escalation Thresholds
    |--------------------------------------------------------------------------
    |
    | Default threshold of distinct eligible citizen flags before a report
    | automatically enters the administrator moderation queue. Urgent safety
    | concerns bypass the ordinary threshold so reviewers can act promptly.
    |
    */
    'queue_threshold' => (int) env('MODERATION_QUEUE_THRESHOLD', 3),
    'high_priority_threshold' => (int) env('MODERATION_HIGH_PRIORITY_THRESHOLD', 5),

    'urgent_reasons' => [
        'exposure_of_personal_info',
        'harassment_or_abuse',
        'hate_speech',
    ],

    /*
    |--------------------------------------------------------------------------
    | Flag Abuse & Spam Prevention
    |--------------------------------------------------------------------------
    */
    'flag_rate_limit_per_hour' => (int) env('MODERATION_FLAG_RATE_LIMIT', 5),
    'flag_ip_rate_limit_per_hour' => (int) env('MODERATION_FLAG_IP_RATE_LIMIT', 25),
    'max_explanation_length' => 1000,

    /*
    |--------------------------------------------------------------------------
    | Administrative Decision Validation
    |--------------------------------------------------------------------------
    */
    'min_decision_reason_length' => 10,
    'max_decision_reason_length' => 2000,

    /*
    |--------------------------------------------------------------------------
    | Repeat-Offender Policy Defaults (Advisory Only — Human Review Required)
    |--------------------------------------------------------------------------
    */
    'repeat_offender_window_days' => (int) env('MODERATION_OFFENDER_WINDOW_DAYS', 90),
    'warning_threshold' => 1,
    'elevated_review_threshold' => 2,
    'repeat_offender_threshold' => (int) env('MODERATION_REPEAT_OFFENDER_THRESHOLD', 3),
    'max_restriction_days' => 365,
];
