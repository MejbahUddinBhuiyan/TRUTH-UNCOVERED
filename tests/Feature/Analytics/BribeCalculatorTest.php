<?php

namespace Tests\Feature\Analytics;

use App\Enums\ReportStatus;
use App\Models\PublicationReview;
use App\Models\PublicCaseSummary;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BribeCalculatorTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/v1/public/analytics/bribe-average';

    private const PRIVACY = [
        'minimum_group_size' => 5,
        'policy' => 'whole_atomic_cohorts_and_small_filter_complement',
    ];

    private User $owner;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->admin = User::factory()->admin()->create();
    }

    private function eligible(?string $amount = '10.00', array $metadata = []): array
    {
        $public = [
            'title' => 'Fictional reviewed public summary',
            'summary' => 'A sanitized fictional summary without individual monetary values.',
            'category' => 'Bribery', 'division' => 'Dhaka', 'district' => 'Dhaka',
            'incident_date' => '2026-01-15', ...$metadata,
        ];
        $report = Report::factory()->for($this->owner)->submitted()->create([
            'status' => ReportStatus::Verified, 'bribe_amount' => $amount,
            'category' => $public['category'], 'division' => $public['division'],
            'district' => $public['district'], 'incident_date' => $public['incident_date'],
        ]);
        $summary = PublicCaseSummary::create([
            ...$public, 'reference' => $report->reference, 'approval_status' => 'approved',
            'visibility' => 'published', 'published_at' => now()->subDay(),
        ]);
        $review = new PublicationReview;
        $review->forceFill([
            ...$public, 'report_id' => $report->id, 'publication_requested' => true,
            'authorization_basis' => 'Fictional explicit permission to publish the sanitized summary.',
            'authorized_by' => $this->admin->id, 'authorized_at' => now()->subDays(2),
            'privacy_cleared' => true, 'privacy_cleared_by' => $this->admin->id,
            'privacy_cleared_at' => now()->subDays(2), 'approval_status' => 'approved',
            'reviewed_by' => $this->admin->id, 'reviewed_at' => now()->subDays(2),
            'aggregate_bribe_amount' => $amount, 'monetary_authorized_by' => $this->admin->id,
            'monetary_authorized_at' => now()->subHour(),
            'monetary_authorization_basis' => 'Fictional explicit permission for aggregate monetary analytics only.',
        ])->save();

        return [$report, $review, $summary];
    }

    private function cohort(array $amounts, array $metadata = []): void
    {
        foreach ($amounts as $amount) {
            $this->eligible($amount, $metadata);
        }
    }

    private function assertResult(?string $average, ?int $sample, array $filters = []): void
    {
        $this->getJson(self::ENDPOINT.'?'.http_build_query($filters))->assertOk()->assertExactJson([
            'data' => [
                'currency' => 'BDT', 'average_amount_bdt' => $average,
                'eligible_sample_count' => $sample, 'insufficient_data' => $sample === null,
                'privacy' => self::PRIVACY,
            ],
        ]);
    }

    public function test_exact_decimal_averages_include_reported_zero_and_use_half_up_rounding_at_large_values(): void
    {
        $this->cohort(['0.00', '0.01', '0.02', '0.03', '0.04']);
        $this->cohort(['0.00', '0.00', '0.00', '0.00', '0.01', '0.02'], ['incident_date' => '2026-02-15']);
        $this->cohort(array_fill(0, 5, '9999999999.99'), [
            'category' => 'Extortion', 'division' => 'Sylhet', 'district' => 'Sylhet',
        ]);

        $this->assertResult('0.02', 5, ['start_date' => '2026-01-01', 'end_date' => '2026-01-31', 'division' => 'Dhaka']);
        $this->assertResult('0.01', 6, ['start_date' => '2026-02-01']);
        $this->assertResult('9999999999.99', 5, ['category' => 'Extortion', 'district' => 'Sylhet']);
        $this->assertResult('3125000000.01', 16);
    }

    public function test_canonical_filters_combine_with_inclusive_dates_and_invalid_inputs_return_422(): void
    {
        $this->cohort(array_fill(0, 5, '100.00'), ['district' => 'Gazipur', 'incident_date' => '2026-01-01']);
        $this->cohort(array_fill(0, 5, '200.00'), ['district' => 'Gazipur', 'incident_date' => '2026-01-31']);
        $this->cohort(array_fill(0, 5, '300.00'), ['category' => 'Extortion', 'district' => 'Gazipur']);
        $this->cohort(array_fill(0, 5, '400.00'), ['division' => 'Sylhet', 'district' => 'Sylhet']);
        $this->cohort(array_fill(0, 5, '500.00'), ['incident_date' => '2026-02-01']);

        $this->assertResult('150.00', 10, [
            'category' => 'Bribery', 'division' => 'Dhaka', 'district' => 'Gazipur',
            'start_date' => '2026-01-01', 'end_date' => '2026-01-31',
        ]);
        $this->assertResult('200.00', 15, ['district' => 'Gazipur']);
        $this->assertResult('300.00', 5, ['category' => 'Extortion']);
        $this->assertResult('400.00', 5, ['division' => 'Sylhet']);
        $this->assertResult('500.00', 5, ['start_date' => '2026-02-01']);
        $this->assertResult('250.00', 20, ['end_date' => '2026-01-31']);

        foreach ([
            [['category' => 'Unknown'], 'category'],
            [['division' => 'Unknown'], 'division'],
            [['division' => 'Dhaka', 'district' => 'Sylhet'], 'district'],
            [['start_date' => '2026-02-30'], 'start_date'],
            [['start_date' => ['2026-01-01'], 'end_date' => '2026-01-31'], 'start_date'],
            [['start_date' => '2026-02-01', 'end_date' => '2026-01-01'], 'end_date'],
        ] as [$filters, $field]) {
            $this->getJson(self::ENDPOINT.'?'.http_build_query($filters))
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }
    }

    public function test_missing_invalid_unauthorized_stale_and_nonpublic_amounts_are_excluded(): void
    {
        $this->cohort(array_fill(0, 5, '10.00'));
        foreach ([
            ['aggregate_bribe_amount' => null], ['monetary_authorized_at' => null],
            ['monetary_authorized_by' => null], ['monetary_authorization_basis' => ''],
            ['publication_requested' => false], ['authorized_by' => null], ['authorized_at' => null],
            ['authorization_basis' => null], ['authorization_basis' => ''],
            ['privacy_cleared' => false], ['privacy_cleared_by' => null], ['privacy_cleared_at' => null],
            ['approval_status' => 'pending'], ['reviewed_by' => null], ['reviewed_at' => null],
            ['revoked_at' => now()], ['monetary_authorized_at' => now()->addDay()],
        ] as $attributes) {
            [, $review] = $this->eligible('9000.00');
            $review->forceFill($attributes)->save();
        }
        foreach ([
            ['visibility' => 'hidden'], ['approval_status' => 'pending'],
            ['published_at' => null], ['published_at' => now()->addDay()],
        ] as $attributes) {
            [, , $summary] = $this->eligible('9000.00');
            $summary->forceFill($attributes)->save();
        }
        foreach ([ReportStatus::Draft, ReportStatus::Submitted] as $status) {
            [$report] = $this->eligible('9000.00');
            $report->forceFill(['status' => $status])->save();
        }
        [$deleted] = $this->eligible('9000.00');
        $deleted->delete();
        [$changed] = $this->eligible('9000.00');
        $changed->forceFill(['bribe_amount' => '9001.00'])->save();
        [$wrongCategory] = $this->eligible('9000.00');
        $wrongCategory->forceFill(['category' => 'Hazard'])->save();
        $this->eligible(null);
        foreach (['malformed', '-1.00', '12.345', '10000000000.00'] as $raw) {
            [$report, $review] = $this->eligible('9000.00');
            DB::table('reports')->where('id', $report->id)->update(['bribe_amount' => $raw]);
            DB::table('publication_reviews')->where('id', $review->id)->update(['aggregate_bribe_amount' => $raw]);
        }

        $this->assertResult('10.00', 5);
    }

    public function test_zero_through_four_eligible_records_share_the_same_insufficient_response(): void
    {
        for ($count = 0; $count < 5; $count++) {
            $this->assertResult(null, null);
            $this->eligible();
        }
        $this->assertResult('10.00', 5);
    }

    public function test_small_atomic_groups_and_complements_withhold_both_average_and_sample_size(): void
    {
        $this->cohort(array_fill(0, 5, '10.00'));
        for ($count = 1; $count < 5; $count++) {
            $this->eligible('9000.00', ['division' => 'Sylhet', 'district' => 'Sylhet']);
            $this->assertResult(null, null);
            $this->assertResult(null, null, ['division' => 'Dhaka']);
        }
        $this->eligible('9000.00', ['division' => 'Sylhet', 'district' => 'Sylhet']);
        $this->assertResult('4505.00', 10);
        $this->assertResult('10.00', 5, ['division' => 'Dhaka']);
    }

    public function test_overlapping_date_ranges_cannot_split_a_fixed_monthly_cohort_even_when_totals_are_large(): void
    {
        $this->cohort(array_fill(0, 6, '10.00'), ['incident_date' => '2026-01-01']);
        $this->cohort(array_fill(0, 4, '100.00'), ['incident_date' => '2026-01-20']);
        $this->cohort(array_fill(0, 5, '20.00'), ['incident_date' => '2026-02-01']);

        // Six selected and nine complementary records still split the same atom.
        $this->assertResult(null, null, ['start_date' => '2026-01-01', 'end_date' => '2026-01-10']);
        $this->assertResult(null, null, ['start_date' => '2026-01-02']);
        // Calendar boundaries need not be month-aligned when the whole atom is selected.
        $this->assertResult('46.00', 10, ['start_date' => '2026-01-01', 'end_date' => '2026-01-25']);
        $this->assertResult('20.00', 5, ['start_date' => '2026-02-01']);
    }

    public function test_unknown_dates_and_districts_form_whole_cohorts_without_becoming_zero_amounts(): void
    {
        $this->cohort(array_fill(0, 5, '10.00'));
        $this->cohort(array_fill(0, 5, '20.00'), ['district' => null, 'incident_date' => null]);

        $this->assertResult('15.00', 10);
        $this->assertResult('10.00', 5, ['district' => 'Dhaka']);
        $this->assertResult('10.00', 5, ['end_date' => '2026-01-31']);
    }

    public function test_public_directory_pages_and_apis_never_include_individual_monetary_values(): void
    {
        [$report] = $this->eligible('6789.12');
        $this->cohort(['40.12', '50.13', '60.14', '70.15']);
        $this->assertResult('1401.93', 5);

        foreach (['/api/v1/public/reports', '/api/v1/public/reports/'.$report->reference] as $url) {
            $this->getJson($url)->assertOk()->assertDontSee('6789.12')
                ->assertDontSee('bribe_amount')->assertDontSee('monetary_authorization');
        }
        foreach (['/public-reports', '/public-reports/'.$report->reference] as $url) {
            $this->get($url)->assertOk()->assertDontSee('6789.12')
                ->assertDontSee('bribe_amount')->assertDontSee('monetary_authorization');
        }
    }
}
