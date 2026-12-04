<?php

namespace App\Services\Trust;

/**
 * Human-readable description of the current scoring policy,
 * built from config/trust.php so it can never drift from the code.
 */
class TrustMethodology
{
    public static function describe(): array
    {
        $p = config('trust');

        return [
            'version' => $p['version'],
            'summary' => __('trust.methodology.summary'),
            'formula' => [
                'outcome_score' => '(k_o × m_o + Σ outcome points) / (k_o + n)',
                'responsiveness_score' => '(k_r × m_r + Σ response points) / (k_r + n_r)',
                'score' => 'w_o × OutcomeScore + w_r × ResponsivenessScore',
            ],
            'parameters' => [
                'outcome' => [
                    'prior_mean' => $p['outcome']['prior_mean'],
                    'prior_weight' => $p['outcome']['prior_weight'],
                    'points' => $p['outcome']['points'],
                ],
                'responsiveness' => $p['responsiveness'],
                'weights' => $p['weights'],
                'minimum_eligible_cases' => $p['minimum_eligible_cases'],
            ],
            'eligibility' => __('trust.methodology.eligibility'),
            'limitations' => __('trust.methodology.limitations'),
        ];
    }
}
