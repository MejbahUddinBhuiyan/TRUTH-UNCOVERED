<?php

/*
|--------------------------------------------------------------------------
| AI-Powered Duplicate Report Detector (Module 2, Feature 2)
|--------------------------------------------------------------------------
| Every value can be changed from .env. Scores are RANKING SIGNALS, not
| probabilities. The final decision is always made by an administrator.
*/

return [

    // Off by default while APP_ENV=testing so the existing test suite never
    // tries to reach the AI service. Duplicate tests switch it on explicitly.
    'enabled' => (bool) env('DUPLICATE_DETECTION_ENABLED', env('APP_ENV') !== 'testing'),

    'service' => [
        'url' => rtrim((string) env('DUPLICATE_AI_URL', 'http://127.0.0.1:8001'), '/'),
        'key' => env('DUPLICATE_AI_KEY'),
        'timeout' => (int) env('DUPLICATE_AI_TIMEOUT', 15),
        'connect_timeout' => (int) env('DUPLICATE_AI_CONNECT_TIMEOUT', 3),
        'retries' => (int) env('DUPLICATE_AI_RETRIES', 2),
        'retry_sleep_ms' => (int) env('DUPLICATE_AI_RETRY_SLEEP_MS', 300),
    ],

    // HTTP: 15s x 3 attempts = 45s + sleeps. Job timeout (80) must stay above
    // that and below queue retry_after (90, config/queue.php). Run the worker
    // with:  php artisan queue:work --timeout=80
    'queue' => [
        'name' => env('DUPLICATE_QUEUE', 'default'),
        'tries' => 3,
        'backoff' => [30, 120, 300],
        'timeout' => 80,
        'unique_for' => 120,
    ],

    'candidates' => [
        'limit' => (int) env('DUPLICATE_CANDIDATE_LIMIT', 50),
        'window_days' => (int) env('DUPLICATE_CANDIDATE_WINDOW_DAYS', 30),
        // ~0.2 degrees is roughly 22 km. Used only when coordinates exist.
        'bbox_degrees' => (float) env('DUPLICATE_CANDIDATE_BBOX_DEGREES', 0.2),
    ],

    // Laravel only stores suggestions at or above this overall score
    // (FastAPI also applies its own review_recommended rule).
    'store_min_overall' => (float) env('DUPLICATE_STORE_MIN_OVERALL', 0.70),

    // Display bands. Lower bound inclusive: 0.85 is "high", 0.70 is "possible".
    'levels' => [
        'high' => 0.85,
        'possible' => 0.70,
    ],

    'backfill_max' => 500,
];
