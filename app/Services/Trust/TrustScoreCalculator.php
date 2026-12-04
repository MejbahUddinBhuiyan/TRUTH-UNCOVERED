<?php

namespace App\Services\Trust;

use App\Enums\OutcomeClassification;
use App\Enums\TrustStatus;
use InvalidArgumentException;

/**
 * Pure maths. No database, no clock, no randomness:
 * the same input and policy always give the same result.
 *
 * Formula (policy values come from config/trust.php):
 *
 *   OutcomeScore        = (k_o × m_o + Σ outcome points)  / (k_o + n)
 *   ResponsivenessScore = (k_r × m_r + Σ response points) / (k_r + n_r)
 *   Score               = w_o × OutcomeScore + w_r × ResponsivenessScore
 *
 *   n   = eligible verified cases
 *   n_r = eligible cases that have a recorded response time
 *   k   = prior weight, m = prior mean, w = component weight
 *
 * The score is published only when n >= minimum_eligible_cases.
 */
class TrustScoreCalculator
{
    private array $policy;

    public function __construct(?array $policy = null)
    {
        $this->policy = $policy ?? config('trust');
        $this->validatePolicy();
    }

    public function version(): string
    {
        return (string) $this->policy['version'];
    }

    public function policy(): array
    {
        return $this->policy;
    }

    /**
     * @param  iterable<CaseOutcomeInput>  $cases  eligible cases, one per case_uuid
     */
    public function calculate(iterable $cases): TrustScoreResult
    {
        $precision = (int) $this->policy['precision'];

        $seen = [];
        $contributions = [];
        $outcomeSum = 0.0;
        $responseSum = 0.0;
        $responseDaysSum = 0;
        $responseCount = 0;
        $counts = ['resolved' => 0, 'partially_resolved' => 0, 'unresolved' => 0];

        foreach ($cases as $case) {
            if (! $case->outcome->isScorable()) {
                throw new InvalidArgumentException(
                    "Case {$case->caseUuid} has no final outcome and cannot be scored."
                );
            }

            // Safety net: the same case never counts twice.
            if (isset($seen[$case->caseUuid])) {
                continue;
            }
            $seen[$case->caseUuid] = true;

            $outcomePoints = $this->outcomePoints($case->outcome);
            $outcomeSum += $outcomePoints;
            $counts[$case->outcome->value]++;

            $responsePoints = null;
            if ($case->responseDays !== null) {
                $responsePoints = $this->responsePoints($case->responseDays);
                $responseSum += $responsePoints;
                $responseDaysSum += $case->responseDays;
                $responseCount++;
            }

            $contributions[] = [
                'case_uuid' => $case->caseUuid,
                'source_id' => $case->sourceId,
                'outcome' => $case->outcome->value,
                'outcome_points' => $outcomePoints,
                'response_days' => $case->responseDays,
                'response_points' => $responsePoints,
            ];
        }

        $n = count($contributions);

        $outcomeScore = round($this->smooth(
            $outcomeSum,
            $n,
            (float) $this->policy['outcome']['prior_mean'],
            (float) $this->policy['outcome']['prior_weight'],
        ), $precision);

        $responsivenessScore = round($this->smooth(
            $responseSum,
            $responseCount,
            (float) $this->policy['responsiveness']['prior_mean'],
            (float) $this->policy['responsiveness']['prior_weight'],
        ), $precision);

        $estimate = round($this->clamp(
            $this->policy['weights']['outcome'] * $outcomeScore
            + $this->policy['weights']['responsiveness'] * $responsivenessScore
        ), $precision);

        $status = match (true) {
            $n === 0 => TrustStatus::NoData,
            $n < (int) $this->policy['minimum_eligible_cases'] => TrustStatus::InsufficientData,
            default => TrustStatus::Scored,
        };

        return new TrustScoreResult(
            status: $status,
            score: $status === TrustStatus::Scored ? $estimate : null,
            estimate: $estimate,
            outcomeScore: $outcomeScore,
            responsivenessScore: $responsivenessScore,
            eligibleCaseCount: $n,
            resolvedCount: $counts['resolved'],
            partiallyResolvedCount: $counts['partially_resolved'],
            unresolvedCount: $counts['unresolved'],
            responseSampleCount: $responseCount,
            averageResponseDays: $responseCount > 0
                ? round($responseDaysSum / $responseCount, $precision)
                : null,
            version: $this->version(),
            contributions: $contributions,
        );
    }

    public function outcomePoints(OutcomeClassification $outcome): float
    {
        return (float) $this->policy['outcome']['points'][$outcome->value];
    }

    /**
     * 100 points up to full_marks_days, 0 from zero_marks_days,
     * a straight line in between.
     */
    public function responsePoints(int $days): float
    {
        $full = (int) $this->policy['responsiveness']['full_marks_days'];
        $zero = (int) $this->policy['responsiveness']['zero_marks_days'];

        if ($days <= $full) {
            return 100.0;
        }

        if ($days >= $zero) {
            return 0.0;
        }

        return round(100 * ($zero - $days) / ($zero - $full), (int) $this->policy['precision']);
    }

    private function smooth(float $sum, int $count, float $priorMean, float $priorWeight): float
    {
        return $this->clamp(($priorWeight * $priorMean + $sum) / ($priorWeight + $count));
    }

    private function clamp(float $value): float
    {
        return max(0.0, min(100.0, $value));
    }

    private function validatePolicy(): void
    {
        $p = $this->policy;

        foreach (['outcome', 'responsiveness'] as $component) {
            if (($p[$component]['prior_weight'] ?? 0) <= 0) {
                throw new InvalidArgumentException("trust.{$component}.prior_weight must be greater than 0.");
            }
        }

        $weights = ($p['weights']['outcome'] ?? 0) + ($p['weights']['responsiveness'] ?? 0);
        if (abs($weights - 1.0) > 0.0001) {
            throw new InvalidArgumentException('trust.weights must add up to 1.');
        }

        if ($p['responsiveness']['zero_marks_days'] <= $p['responsiveness']['full_marks_days']) {
            throw new InvalidArgumentException('trust.responsiveness.zero_marks_days must be after full_marks_days.');
        }

        foreach ($p['outcome']['points'] as $points) {
            if ($points < 0 || $points > 100) {
                throw new InvalidArgumentException('Outcome points must be between 0 and 100.');
            }
        }
    }
}
