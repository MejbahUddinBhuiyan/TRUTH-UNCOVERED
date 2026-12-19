<?php

namespace Database\Factories;

use App\Models\DuplicateReportMatch;
use App\Models\Report;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DuplicateReportMatch>
 */
class DuplicateReportMatchFactory extends Factory
{
    public function definition(): array
    {
        $x = Report::factory()->submitted()->create();
        $y = Report::factory()->submitted()->create();
        [$a, $b] = DuplicateReportMatch::canonicalPair($x->id, $y->id);

        return [
            'report_a_id' => $a,
            'report_b_id' => $b,
            'text_similarity' => 0.9100,
            'location_similarity' => 0.8500,
            'distance_km' => 0.400,
            'time_similarity' => 0.9000,
            'overall_similarity' => 0.8900,
            'match_reason_codes' => ['SIMILAR_DESCRIPTION', 'NEARBY_GPS', 'SIMILAR_TIME'],
            'review_status' => DuplicateReportMatch::PENDING,
        ];
    }

    public function forReports(Report $x, Report $y): static
    {
        [$a, $b] = DuplicateReportMatch::canonicalPair($x->id, $y->id);

        return $this->state(fn () => ['report_a_id' => $a, 'report_b_id' => $b]);
    }

    public function score(float $overall): static
    {
        return $this->state(fn () => ['overall_similarity' => $overall]);
    }
}
