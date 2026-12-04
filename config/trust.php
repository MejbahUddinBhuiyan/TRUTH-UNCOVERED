<?php

/*
|--------------------------------------------------------------------------
| Community Trust Score policy
|--------------------------------------------------------------------------
|
| Every number used by the Trust Score Engine lives here, under one
| version label. Changing any value means bumping "version" so stored
| scores, contributions and audit logs always say which policy made them.
|
| These are illustrative project parameters, approved for a university
| prototype. They are NOT authoritative measurements of real-world trust.
|
*/

return [

    'version' => 'v1.0',

    /*
    | Outcome component (Bayesian-smoothed).
    | Score = (prior_weight × prior_mean + Σ outcome points)
    |         / (prior_weight + eligible case count)
    */
    'outcome' => [
        'prior_mean' => 50,
        'prior_weight' => 5,
        'points' => [
            'resolved' => 100,
            'partially_resolved' => 60,
            'unresolved' => 20,
        ],
    ],

    /*
    | Responsiveness component (also Bayesian-smoothed).
    | Each eligible case with a recorded response time gets points:
    |   days <= full_marks_days             → 100
    |   days >= zero_marks_days             → 0
    |   in between                          → straight line from 100 to 0
    | Cases with no recorded response time are left out of this component.
    */
    'responsiveness' => [
        'prior_mean' => 50,
        'prior_weight' => 5,
        'full_marks_days' => 7,
        'zero_marks_days' => 60,
    ],

    /*
    | Final score = outcome × outcome weight + responsiveness × its weight.
    | Weights must add up to 1.
    */
    'weights' => [
        'outcome' => 0.8,
        'responsiveness' => 0.2,
    ],

    /*
    | Below this many eligible verified cases the public sees
    | "Insufficient Data" instead of a number.
    */
    'minimum_eligible_cases' => 5,

    // Decimal places used when storing and showing scores.
    'precision' => 2,

];
