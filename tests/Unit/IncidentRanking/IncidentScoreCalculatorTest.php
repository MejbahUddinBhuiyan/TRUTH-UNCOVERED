<?php

namespace Tests\Unit\IncidentRanking;

use App\Enums\IncidentScoreStatus;
use App\Services\IncidentRanking\IncidentScoreCalculator;
use InvalidArgumentException;
use Tests\TestCase;

class IncidentScoreCalculatorTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function policy(array $overrides = []): array
    {
        return array_replace_recursive([
            'version' => 'test-policy',
            'weights' => ['low' => 1, 'moderate' => 2, 'high' => 3],
            'constant' => 20,
            'minimum_eligible_reports' => 5,
            'precision' => 2,
        ], $overrides);
    }

    private function calculator(array $overrides = []): IncidentScoreCalculator
    {
        return new IncidentScoreCalculator($this->policy($overrides));
    }

    public function test_example_a_gives_forty(): void
    {
        $result = $this->calculator()->calculate(5, 5, 5);

        $this->assertSame(30, $result->weightedPoints);
        $this->assertSame(15, $result->eligibleCount);
        $this->assertEqualsWithDelta(40.00, $result->score, 0.00001);
        $this->assertSame(IncidentScoreStatus::Scored, $result->status);
    }

    public function test_example_b_rounds_to_two_places_and_ranks_below_example_a(): void
    {
        $a = $this->calculator()->calculate(5, 5, 5);
        $b = $this->calculator()->calculate(10, 5, 5);

        $this->assertSame(35, $b->weightedPoints);
        $this->assertEqualsWithDelta(36.36, $b->score, 0.00001);
        $this->assertGreaterThan($b->score, $a->score);
    }

    public function test_no_reports_means_no_data_and_never_a_perfect_score(): void
    {
        $result = $this->calculator()->calculate(0, 0, 0);

        $this->assertSame(IncidentScoreStatus::NoData, $result->status);
        $this->assertNull($result->score);
        $this->assertNull($result->estimate);
        $this->assertSame(0, $result->weightedPoints);
    }

    public function test_minimum_threshold_boundary(): void
    {
        $below = $this->calculator()->calculate(2, 1, 1);
        $this->assertSame(4, $below->eligibleCount);
        $this->assertSame(IncidentScoreStatus::InsufficientData, $below->status);
        $this->assertNull($below->score);
        $this->assertNotNull($below->estimate);

        $exact = $this->calculator()->calculate(2, 2, 1);
        $this->assertSame(5, $exact->eligibleCount);
        $this->assertSame(IncidentScoreStatus::Scored, $exact->status);
        $this->assertNotNull($exact->score);
    }

    public function test_seriousness_changes_the_score_for_the_same_report_count(): void
    {
        $allLow = $this->calculator()->calculate(5, 0, 0);
        $allHigh = $this->calculator()->calculate(0, 0, 5);

        $this->assertEqualsWithDelta(80.00, $allLow->score, 0.00001);
        $this->assertEqualsWithDelta(57.14, $allHigh->score, 0.00001);
        $this->assertGreaterThan($allHigh->score, $allLow->score);
    }

    public function test_rounding_uses_the_configured_precision(): void
    {
        $twoPlaces = $this->calculator(['minimum_eligible_reports' => 1])->calculate(1, 0, 0);
        $this->assertEqualsWithDelta(95.24, $twoPlaces->score, 0.00001);

        $oneDecimal = $this->calculator(['minimum_eligible_reports' => 1, 'precision' => 1])->calculate(1, 0, 0);
        $this->assertEqualsWithDelta(95.2, $oneDecimal->score, 0.00001);
    }

    public function test_constant_and_weights_are_configurable(): void
    {
        $result = $this->calculator(['constant' => 10])->calculate(5, 5, 5);
        $this->assertEqualsWithDelta(25.00, $result->score, 0.00001);

        $heavy = $this->calculator(['weights' => ['high' => 5]])->calculate(0, 0, 5);
        $this->assertSame(25, $heavy->weightedPoints);
    }

    public function test_same_input_always_gives_the_same_result(): void
    {
        $this->assertEquals(
            $this->calculator()->calculate(7, 3, 2),
            $this->calculator()->calculate(7, 3, 2)
        );
    }

    public function test_negative_counts_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->calculator()->calculate(-1, 0, 0);
    }

    public function test_invalid_policies_are_rejected(): void
    {
        foreach ([
            ['constant' => 0],
            ['minimum_eligible_reports' => 0],
            ['precision' => 9],
            ['weights' => ['high' => 0]],
        ] as $bad) {
            try {
                $this->calculator($bad);
                $this->fail('Expected the policy '.json_encode($bad).' to be rejected.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_default_config_loads_and_matches_the_documented_formula(): void
    {
        $result = (new IncidentScoreCalculator)->calculate(5, 5, 5);

        $this->assertSame('incident-v1.0', $result->version);
        $this->assertEqualsWithDelta(40.00, $result->score, 0.00001);
    }
}
