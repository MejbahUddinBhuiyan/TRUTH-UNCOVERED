<?php

namespace App\Services\IncidentRanking;

use App\Enums\IncidentScoreStatus;
use App\Enums\ReportSeverity;
use InvalidArgumentException;

/**
 * Pure maths. No database, no clock, no randomness:
 * the same input and policy always give the same result.
 *
 * Formula (policy values come from config/incident_ranking.php):
 *
 *   W     = (L x w_low) + (M x w_moderate) + (H x w_high)
 *   Score = (100 x K) / (K + W)          rounded to "precision" places
 *
 *   L, M, H = eligible verified reports of low / moderate / high severity
 *   K       = the configurable constant (default 20)
 *
 * Higher scores mean fewer weighted eligible incidents. An institution with
 * no eligible reports never receives a perfect score: it has no data.
 * The score is published only when the eligible count reaches the minimum.
 */
class IncidentScoreCalculator
{
    /** @var array<string, mixed> */
    private array $policy;

    /**
     * @param  array<string, mixed>|null  $policy
     */
    public function __construct(?array $policy = null)
    {
        $this->policy = $policy ?? (array) config('incident_ranking');
        $this->validatePolicy();
    }

    public function version(): string
    {
        return (string) $this->policy['version'];
    }

    /**
     * @return array<string, mixed>
     */
    public function policy(): array
    {
        return $this->policy;
    }

    public function weightFor(ReportSeverity $severity): int
    {
        return (int) $this->policy['weights'][$severity->value];
    }

    public function weightedPoints(int $low, int $moderate, int $high): int
    {
        $this->assertCounts($low, $moderate, $high);

        return $low * $this->weightFor(ReportSeverity::Low)
            + $moderate * $this->weightFor(ReportSeverity::Moderate)
            + $high * $this->weightFor(ReportSeverity::High);
    }

    public function calculate(int $low, int $moderate, int $high): IncidentScoreResult
    {
        $points = $this->weightedPoints($low, $moderate, $high);
        $total = $low + $moderate + $high;
        $minimum = (int) $this->policy['minimum_eligible_reports'];

        $status = match (true) {
            $total === 0 => IncidentScoreStatus::NoData,
            $total < $minimum => IncidentScoreStatus::InsufficientData,
            default => IncidentScoreStatus::Scored,
        };

        $estimate = $total === 0 ? null : $this->scoreFor($points);

        return new IncidentScoreResult(
            status: $status,
            score: $status === IncidentScoreStatus::Scored ? $estimate : null,
            estimate: $estimate,
            lowCount: $low,
            moderateCount: $moderate,
            highCount: $high,
            eligibleCount: $total,
            weightedPoints: $points,
            version: $this->version(),
        );
    }

    private function scoreFor(int $weightedPoints): float
    {
        $constant = (float) $this->policy['constant'];

        return round(
            (100 * $constant) / ($constant + $weightedPoints),
            (int) $this->policy['precision']
        );
    }

    private function assertCounts(int $low, int $moderate, int $high): void
    {
        if ($low < 0 || $moderate < 0 || $high < 0) {
            throw new InvalidArgumentException('Report counts cannot be negative.');
        }
    }

    private function validatePolicy(): void
    {
        $p = $this->policy;

        if (($p['constant'] ?? 0) <= 0) {
            throw new InvalidArgumentException('incident_ranking.constant must be greater than 0.');
        }

        if (($p['minimum_eligible_reports'] ?? 0) < 1) {
            throw new InvalidArgumentException('incident_ranking.minimum_eligible_reports must be at least 1.');
        }

        $precision = $p['precision'] ?? -1;
        if ($precision < 0 || $precision > 4) {
            throw new InvalidArgumentException('incident_ranking.precision must be between 0 and 4.');
        }

        foreach (ReportSeverity::values() as $severity) {
            $weight = $p['weights'][$severity] ?? 0;

            if (! is_int($weight) || $weight < 1) {
                throw new InvalidArgumentException("incident_ranking.weights.{$severity} must be a whole number of at least 1.");
            }
        }
    }
}
