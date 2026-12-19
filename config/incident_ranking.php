<?php

/*
|--------------------------------------------------------------------------
| Verified Incident Score policy
|--------------------------------------------------------------------------
|
| This is the incident-count x seriousness ranking. It is SEPARATE from the
| Community Trust Score (config/trust.php), which measures case outcomes and
| response time. The two numbers must never be shown under the same name.
|
| The values below are academic project assumptions. They are NOT an
| empirically validated national standard. Changing any value means bumping
| "version", so stored scores always say which policy produced them.
|
*/

return [

    'version' => 'incident-v1.0',

    // Weight of one eligible verified report, by severity.
    'weights' => [
        'low' => 1,
        'moderate' => 2,
        'high' => 3,
    ],

    // W = (low x 1) + (moderate x 2) + (high x 3)
    // Score = (100 x constant) / (constant + W)
    'constant' => 20,

    // Below this many eligible reports the public sees "Insufficient
    // verified data" instead of a score, a rank or a breakdown.
    'minimum_eligible_reports' => 5,

    // Decimal places used when storing and showing scores.
    'precision' => 2,

];
