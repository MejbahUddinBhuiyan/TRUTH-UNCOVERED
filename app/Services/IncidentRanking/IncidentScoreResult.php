<?php

namespace App\Services\IncidentRanking;

use App\Enums\IncidentScoreStatus;

/**
 * Immutable result of one score calculation.
 *
 * "score" is the value that may be published (null unless status is
 * Scored). "estimate" is kept for administrators and the audit trail even
 * when there is not enough data to publish it.
 */
final readonly class IncidentScoreResult
{
    public function __construct(
        public IncidentScoreStatus $status,
        public ?float $score,
        public ?float $estimate,
        public int $lowCount,
        public int $moderateCount,
        public int $highCount,
        public int $eligibleCount,
        public int $weightedPoints,
        public string $version,
    ) {}

    public function isScored(): bool
    {
        return $this->status === IncidentScoreStatus::Scored;
    }
}
