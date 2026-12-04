<?php

namespace App\Services\Trust;

use App\Enums\TrustStatus;
use App\Models\InstitutionTrustScore;

/**
 * The ONLY place that decides which trust fields the public may see.
 * Used by both the API resources and the web pages, so they always agree.
 *
 * Never exposed: the unpublished estimate, case UUIDs, reviewer data,
 * review notes, or any per-case detail.
 */
class PublicTrustView
{
    public static function make(?InstitutionTrustScore $score): array
    {
        $minimum = (int) config('trust.minimum_eligible_cases');

        if ($score === null) {
            return [
                'status' => TrustStatus::NoData->value,
                'score' => null,
                'eligible_case_count' => 0,
                'minimum_eligible_cases' => $minimum,
                'cases_needed' => $minimum,
                'components' => null,
                'breakdown' => ['resolved' => 0, 'partially_resolved' => 0, 'unresolved' => 0],
                'response' => ['sample_count' => 0, 'average_days' => null],
                'calculation_version' => config('trust.version'),
                'calculated_at' => null,
            ];
        }

        $scored = $score->isScored();

        return [
            'status' => $score->status->value,
            'score' => $scored ? $score->score : null,
            'eligible_case_count' => $score->eligible_case_count,
            'minimum_eligible_cases' => $minimum,
            'cases_needed' => max(0, $minimum - $score->eligible_case_count),
            // Component scores only once the result is publishable.
            'components' => $scored ? [
                'outcome_score' => $score->outcome_score,
                'responsiveness_score' => $score->responsiveness_score,
                'outcome_weight' => (float) config('trust.weights.outcome'),
                'responsiveness_weight' => (float) config('trust.weights.responsiveness'),
            ] : null,
            // Aggregate counts are safe to show: they contain no case details.
            'breakdown' => [
                'resolved' => $score->resolved_count,
                'partially_resolved' => $score->partially_resolved_count,
                'unresolved' => $score->unresolved_count,
            ],
            'response' => [
                'sample_count' => $score->response_sample_count,
                'average_days' => $score->average_response_days,
            ],
            'calculation_version' => $score->calculation_version,
            'calculated_at' => $score->calculated_at?->toIso8601String(),
        ];
    }
}
