<?php

namespace Tests\Feature\Analytics;

use App\Enums\ReportStatus;
use App\Models\PublicCaseSummary;
use App\Models\Report;
use App\Models\ReportFollowUp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class IncidentAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/v1/public/analytics/incidents';

    private const PRIVACY = [
        'minimum_group_size' => 5,
        'suppression' => 'whole_partition_and_small_filter_complement',
        'withheld_value' => null,
    ];

    private function summaries(int $count, array $attributes = []): void
    {
        for ($i = 0; $i < $count; $i++) {
            PublicCaseSummary::create([
                'reference' => 'TU-ANALYTICS-'.Str::upper(Str::random(12)),
                'title' => 'Case title must stay absent from analytics',
                'summary' => 'Case narrative must stay absent from analytics',
                'institution_name' => 'Individual institution must stay absent',
                'category' => 'Hazard',
                'division' => 'Dhaka',
                'district' => 'Dhaka',
                'incident_date' => '2026-01-15',
                'approval_status' => 'approved',
                'visibility' => 'published',
                'published_at' => now()->subDay(),
                ...$attributes,
            ]);
        }
    }

    private function endpoint(array $filters = []): string
    {
        return self::ENDPOINT.'?'.http_build_query($filters);
    }

    private function assertWithheld(array $filters = []): void
    {
        $this->getJson($this->endpoint($filters))->assertOk()->assertExactJson([
            'data' => [
                'total' => null,
                'by_category' => null,
                'by_division' => null,
                'by_district' => null,
                'by_month' => null,
                'privacy' => self::PRIVACY,
            ],
        ]);
    }

    public function test_guest_receives_exact_totals_and_safe_category_regional_and_monthly_aggregates_only(): void
    {
        $this->summaries(7);
        $this->summaries(5, [
            'category' => 'Bribery', 'division' => 'Sylhet', 'district' => 'Sylhet',
            'incident_date' => '2026-02-01',
        ]);

        $this->getJson(self::ENDPOINT)->assertOk()->assertExactJson([
            'data' => [
                'total' => 12,
                'by_category' => [['category' => 'Bribery', 'count' => 5], ['category' => 'Hazard', 'count' => 7]],
                'by_division' => [['division' => 'Dhaka', 'count' => 7], ['division' => 'Sylhet', 'count' => 5]],
                'by_district' => [
                    ['division' => 'Dhaka', 'district' => 'Dhaka', 'count' => 7],
                    ['division' => 'Sylhet', 'district' => 'Sylhet', 'count' => 5],
                ],
                'by_month' => [['month' => '2026-01', 'count' => 7], ['month' => '2026-02', 'count' => 5]],
                'privacy' => self::PRIVACY,
            ],
        ]);
    }

    public function test_filters_combine_exact_metadata_with_inclusive_incident_dates_and_allow_district_only(): void
    {
        $this->summaries(1, ['incident_date' => '2026-01-01']);
        $this->summaries(4);
        $this->summaries(1, ['incident_date' => '2026-01-31']);
        foreach ([
            ['division' => 'Sylhet', 'district' => 'Sylhet'],
            ['district' => 'Gazipur'],
            ['category' => 'Bribery'],
            ['incident_date' => '2025-12-31'],
            ['incident_date' => '2026-02-01'],
            ['incident_date' => null],
        ] as $attributes) {
            $this->summaries(5, $attributes);
        }

        $this->getJson($this->endpoint([
            'division' => 'Dhaka', 'district' => 'Dhaka', 'category' => 'Hazard',
            'start_date' => '2026-01-01', 'end_date' => '2026-01-31',
        ]))->assertOk()->assertJsonPath('data.total', 6)
            ->assertJsonPath('data.by_month', [['month' => '2026-01', 'count' => 6]]);
        $this->getJson($this->endpoint(['district' => 'Dhaka']))
            ->assertOk()->assertJsonPath('data.total', 26);
        $this->getJson($this->endpoint(['start_date' => '2026-01-01']))
            ->assertOk()->assertJsonPath('data.total', 26);
        $this->getJson($this->endpoint(['end_date' => '2026-01-31']))
            ->assertOk()->assertJsonPath('data.total', 26);
    }

    public function test_invalid_filters_and_non_scalar_inputs_return_validation_errors(): void
    {
        foreach ([
            [['category' => 'Unrecognized'], 'category'],
            [['division' => 'Unrecognized'], 'division'],
            [['district' => 'Unrecognized'], 'district'],
            [['division' => 'Dhaka', 'district' => 'Sylhet'], 'district'],
            [['start_date' => '2026-02-01', 'end_date' => '2026-01-01'], 'end_date'],
            [['start_date' => '2026-02-30'], 'start_date'],
            [['end_date' => '2026/01/31'], 'end_date'],
            [['division' => ['Dhaka']], 'division'],
            [['district' => ['Dhaka']], 'district'],
            [['category' => ['Hazard']], 'category'],
            [['start_date' => ['2026-01-01'], 'end_date' => '2026-01-31'], 'start_date'],
            [['end_date' => ['2026-01-31']], 'end_date'],
        ] as [$filters, $field]) {
            $this->getJson($this->endpoint($filters))->assertUnprocessable()->assertJsonValidationErrors($field);
        }
    }

    public function test_only_published_approved_summaries_count_and_follow_ups_never_add_incidents(): void
    {
        $parent = Report::factory()->submitted()->create();
        Report::factory()->draft()->create();
        Report::factory()->submitted()->create(['status' => ReportStatus::Verified]);
        $this->summaries(4);
        $this->summaries(1, ['reference' => $parent->reference]);
        foreach ([
            ['approval_status' => 'pending'],
            ['approval_status' => 'rejected'],
            ['visibility' => 'hidden'],
            ['published_at' => null],
            ['published_at' => now()->addDay()],
        ] as $attributes) {
            $this->summaries(1, $attributes);
        }
        for ($i = 0; $i < 2; $i++) {
            ReportFollowUp::create([
                'report_id' => $parent->id, 'user_id' => $parent->user_id,
                'content' => 'Private follow-up must stay absent from analytics',
                'idempotency_key' => (string) Str::uuid(), 'submitted_at' => now(),
            ]);
        }

        $response = $this->getJson(self::ENDPOINT)->assertOk()->assertJsonPath('data.total', 5)
            ->assertJsonPath('data.by_category', [['category' => 'Hazard', 'count' => 5]]);
        foreach ([$parent->reference, $parent->description, 'Case title', 'Case narrative', 'Individual institution', 'Private follow-up'] as $privateText) {
            $this->assertStringNotContainsString($privateText, $response->getContent());
        }
    }

    public function test_missing_dates_and_districts_remain_in_totals_but_are_not_labeled_as_known_groups(): void
    {
        $this->summaries(5);
        $this->summaries(5, ['district' => null, 'incident_date' => null]);

        $this->getJson(self::ENDPOINT)->assertOk()->assertJsonPath('data.total', 10)
            ->assertJsonPath('data.by_category', [['category' => 'Hazard', 'count' => 10]])
            ->assertJsonPath('data.by_division', [['division' => 'Dhaka', 'count' => 10]])
            ->assertJsonPath('data.by_district', [['division' => 'Dhaka', 'district' => 'Dhaka', 'count' => 5]])
            ->assertJsonPath('data.by_month', [['month' => '2026-01', 'count' => 5]]);
    }

    public function test_cohorts_of_zero_through_four_share_the_same_withheld_response(): void
    {
        for ($count = 0; $count < 5; $count++) {
            $this->assertWithheld();
            $this->summaries(1);
        }
    }

    public function test_any_small_bucket_withholds_its_entire_partition_including_unknowns(): void
    {
        $this->summaries(5);
        $this->summaries(1, [
            'category' => 'Bribery', 'division' => 'Sylhet', 'district' => null, 'incident_date' => null,
        ]);

        $this->getJson(self::ENDPOINT)->assertOk()->assertJsonPath('data.total', 6)
            ->assertJsonPath('data.by_category', null)->assertJsonPath('data.by_division', null)
            ->assertJsonPath('data.by_district', null)->assertJsonPath('data.by_month', null);
    }

    public function test_filtered_totals_are_withheld_when_the_public_complement_is_small(): void
    {
        $this->summaries(6);
        $this->summaries(1, ['division' => 'Sylhet', 'district' => 'Sylhet']);

        $this->getJson(self::ENDPOINT)->assertOk()->assertJsonPath('data.total', 7);
        $this->assertWithheld(['division' => 'Dhaka']);
        $this->assertWithheld(['division' => 'Sylhet']);
        $this->getJson($this->endpoint(['category' => 'Hazard']))
            ->assertOk()->assertJsonPath('data.total', 7);
    }
}
