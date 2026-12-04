<?php

namespace App\Services\Trust;

use App\Enums\TrustStatus;

/**
 * Immutable result of one calculation. Nothing in here touches the database.
 */
final class TrustScoreResult
{
    /**
     * @param  list<array{case_uuid: string, source_id: ?int, outcome: string, outcome_points: float, response_days: ?int, response_points: ?float}>  $contributions
     */
    public function __construct(
        public readonly TrustStatus $status,
        public readonly ?float $score,
        public readonly float $estimate,
        public readonly float $outcomeScore,
        public readonly float $responsivenessScore,
        public readonly int $eligibleCaseCount,
        public readonly int $resolvedCount,
        public readonly int $partiallyResolvedCount,
        public readonly int $unresolvedCount,
        public readonly int $responseSampleCount,
        public readonly ?float $averageResponseDays,
        public readonly string $version,
        public readonly array $contributions,
    ) {}

    public function toArray(): array
    {
        return [
            'status' => $this->status->value,
            'score' => $this->score,
            'estimate' => $this->estimate,
            'outcome_score' => $this->outcomeScore,
            'responsiveness_score' => $this->responsivenessScore,
            'eligible_case_count' => $this->eligibleCaseCount,
            'resolved_count' => $this->resolvedCount,
            'partially_resolved_count' => $this->partiallyResolvedCount,
            'unresolved_count' => $this->unresolvedCount,
            'response_sample_count' => $this->responseSampleCount,
            'average_response_days' => $this->averageResponseDays,
            'calculation_version' => $this->version,
        ];
    }
}
