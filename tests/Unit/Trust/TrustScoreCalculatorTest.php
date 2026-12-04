<?php

namespace Tests\Unit\Trust;

use App\Enums\OutcomeClassification as O;
use App\Enums\TrustStatus;
use App\Services\Trust\CaseOutcomeInput;
use App\Services\Trust\TrustScoreCalculator;
use InvalidArgumentException;
use Tests\TestCase;

class TrustScoreCalculatorTest extends TestCase
{
    private function calculator(array $overrides = []): TrustScoreCalculator
    {
        return new TrustScoreCalculator(array_replace_recursive(config('trust'), $overrides));
    }

    /**
     * @return list<CaseOutcomeInput>
     */
    private function cases(array $outcomes, array $days = []): array
    {
        $cases = [];
        foreach ($outcomes as $i => $outcome) {
            $cases[] = new CaseOutcomeInput('case-'.$i, $outcome, $days[$i] ?? null);
        }

        return $cases;
    }

    public function test_zero_eligible_cases_gives_no_data_and_neutral_estimate(): void
    {
        $result = $this->calculator()->calculate([]);

        $this->assertSame(TrustStatus::NoData, $result->status);
        $this->assertNull($result->score);
        $this->assertSame(50.0, $result->estimate);
        $this->assertSame(0, $result->eligibleCaseCount);
        $this->assertNull($result->averageResponseDays);
    }

    public function test_prior_weighting_pulls_a_single_case_toward_fifty(): void
    {
        $result = $this->calculator()->calculate($this->cases([O::Resolved]));

        // (5 × 50 + 100) / (5 + 1) = 58.33 — not 100.
        $this->assertSame(58.33, $result->outcomeScore);
        $this->assertSame(TrustStatus::InsufficientData, $result->status);
        $this->assertNull($result->score, 'An insufficient result must never publish a score.');
    }

    public function test_score_is_published_exactly_at_the_minimum(): void
    {
        $four = $this->calculator()->calculate($this->cases(array_fill(0, 4, O::Resolved)));
        $five = $this->calculator()->calculate($this->cases(array_fill(0, 5, O::Resolved)));

        $this->assertSame(TrustStatus::InsufficientData, $four->status);
        $this->assertSame(TrustStatus::Scored, $five->status);
        $this->assertSame($five->estimate, $five->score);
    }

    public function test_documented_worked_example(): void
    {
        $result = $this->calculator()->calculate($this->cases(
            [O::Resolved, O::Resolved, O::Resolved, O::Resolved, O::PartiallyResolved, O::Unresolved],
            [0 => 5, 1 => 30],
        ));

        // Outcome: (250 + 400 + 60 + 20) / 11 = 66.36
        $this->assertSame(66.36, $result->outcomeScore);
        // Response points: 5 d → 100, 30 d → 56.6; (250 + 156.6) / 7 = 58.09
        $this->assertSame(58.09, $result->responsivenessScore);
        // 0.8 × 66.36 + 0.2 × 58.09 = 64.71
        $this->assertSame(64.71, $result->score);
        $this->assertSame(4, $result->resolvedCount);
        $this->assertSame(1, $result->partiallyResolvedCount);
        $this->assertSame(1, $result->unresolvedCount);
        $this->assertSame(2, $result->responseSampleCount);
        $this->assertSame(17.5, $result->averageResponseDays);
    }

    public function test_response_points_follow_the_linear_rule(): void
    {
        $c = $this->calculator();

        $this->assertSame(100.0, $c->responsePoints(0));
        $this->assertSame(100.0, $c->responsePoints(7));
        $this->assertSame(98.11, $c->responsePoints(8));
        $this->assertSame(0.0, $c->responsePoints(60));
        $this->assertSame(0.0, $c->responsePoints(400));
    }

    public function test_score_always_stays_between_0_and_100(): void
    {
        $best = $this->calculator()->calculate($this->cases(array_fill(0, 200, O::Resolved), array_fill(0, 200, 1)));
        $worst = $this->calculator()->calculate($this->cases(array_fill(0, 200, O::Unresolved), array_fill(0, 200, 365)));

        foreach ([$best, $worst] as $result) {
            $this->assertGreaterThanOrEqual(0, $result->score);
            $this->assertLessThanOrEqual(100, $result->score);
        }

        $this->assertGreaterThan(95, $best->score);
        $this->assertLessThan(20, $worst->score);
    }

    public function test_more_evidence_moves_the_score_further_from_the_prior(): void
    {
        $few = $this->calculator()->calculate($this->cases(array_fill(0, 5, O::Unresolved)));
        $many = $this->calculator()->calculate($this->cases(array_fill(0, 50, O::Unresolved)));

        $this->assertLessThan($few->outcomeScore, $many->outcomeScore);
    }

    public function test_the_same_case_is_never_counted_twice(): void
    {
        $result = $this->calculator()->calculate([
            new CaseOutcomeInput('same', O::Resolved),
            new CaseOutcomeInput('same', O::Resolved),
            new CaseOutcomeInput('other', O::Unresolved),
        ]);

        $this->assertSame(2, $result->eligibleCaseCount);
        $this->assertCount(2, $result->contributions);
    }

    public function test_pending_outcomes_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->calculator()->calculate([new CaseOutcomeInput('p', O::Pending)]);
    }

    public function test_results_are_deterministic(): void
    {
        $cases = $this->cases([O::Resolved, O::Unresolved, O::PartiallyResolved, O::Resolved, O::Resolved], [3, 70, 20]);

        $this->assertEquals(
            $this->calculator()->calculate($cases)->toArray(),
            $this->calculator()->calculate($cases)->toArray(),
        );
    }

    public function test_calculation_version_is_recorded(): void
    {
        $result = $this->calculator(['version' => 'test-9'])->calculate([]);

        $this->assertSame('test-9', $result->version);
    }

    public function test_invalid_policy_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->calculator(['weights' => ['outcome' => 0.9, 'responsiveness' => 0.3]]);
    }

    public function test_zero_prior_weight_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->calculator(['outcome' => ['prior_weight' => 0]]);
    }
}
