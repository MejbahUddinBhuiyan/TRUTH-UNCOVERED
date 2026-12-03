<?php

namespace Tests\Feature;

use App\Models\PublicCaseSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PublicCaseDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private function createReport(
        array $attributes = []
    ): PublicCaseSummary {
        return PublicCaseSummary::create(array_merge([
            'reference' => 'TU-TEST-'.Str::upper(Str::random(12)),
            'title' => 'Fictional Public Report',
            'summary' => 'Demonstration report for API testing.',
            'category' => 'Hazard',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'institution_name' => 'Example Office',
            'incident_date' => now()->subDays(5)->toDateString(),
            'approval_status' => 'approved',
            'visibility' => 'published',
            'published_at' => now()->subDay(),
        ], $attributes));
    }

    public function test_directory_shows_only_public_reports(): void
    {
        $visible = $this->createReport();

        $this->createReport([
            'approval_status' => 'pending',
        ]);

        $this->createReport([
            'visibility' => 'hidden',
        ]);

        $this->createReport([
            'published_at' => now()->addDay(),
        ]);

        $this->getJson('/api/v1/public/reports')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath(
                'data.0.reference',
                $visible->reference
            );
    }

    public function test_guest_can_view_public_report_details(): void
    {
        $report = $this->createReport();

        $this->getJson(
            "/api/v1/public/reports/{$report->reference}"
        )
            ->assertOk()
            ->assertJsonPath(
                'data.reference',
                $report->reference
            )
            ->assertJsonPath(
                'data.title',
                'Fictional Public Report'
            )
            ->assertJsonMissingPath('data.approval_status')
            ->assertJsonMissingPath('data.visibility');
    }

    public function test_non_public_reports_return_404(): void
    {
        $pending = $this->createReport([
            'approval_status' => 'pending',
        ]);

        $hidden = $this->createReport([
            'visibility' => 'hidden',
        ]);

        $future = $this->createReport([
            'published_at' => now()->addDay(),
        ]);

        foreach ([$pending, $hidden, $future] as $report) {
            $this->getJson(
                "/api/v1/public/reports/{$report->reference}"
            )->assertNotFound();
        }
    }

    public function test_search_category_and_division_filters(): void
    {
        $this->createReport([
            'title' => 'Fictional Road Hazard',
            'category' => 'Hazard',
            'division' => 'Dhaka',
        ]);

        $this->createReport([
            'title' => 'Fictional Service Complaint',
            'category' => 'Bribery',
            'division' => 'Sylhet',
        ]);

        $this->getJson(
            '/api/v1/public/reports?search=Road'
            .'&category=Hazard&division=Dhaka'
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.title',
                'Fictional Road Hazard'
            );
    }

    public function test_date_range_filtering(): void
    {
        $this->createReport([
            'title' => 'Recent Report',
            'incident_date' => now()->subDays(3)->toDateString(),
        ]);

        $this->createReport([
            'title' => 'Old Report',
            'incident_date' => now()->subDays(40)->toDateString(),
        ]);

        $from = now()->subDays(7)->toDateString();
        $to = now()->toDateString();

        $this->getJson(
            "/api/v1/public/reports?from={$from}&to={$to}"
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Recent Report');
    }

    public function test_pagination_works(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->createReport([
                'title' => "Fictional Report {$i}",
            ]);
        }

        $this->getJson(
            '/api/v1/public/reports?per_page=2&page=2'
        )
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.per_page', 2);
    }

    public function test_filter_options_exclude_private_reports(): void
    {
        $this->createReport([
            'category' => 'Hazard',
            'division' => 'Dhaka',
        ]);

        $this->createReport([
            'category' => 'Bribery',
            'division' => 'Sylhet',
        ]);

        $this->createReport([
            'category' => 'Harassment',
            'division' => 'Khulna',
            'approval_status' => 'pending',
        ]);

        $this->getJson('/api/v1/public/report-filters')
            ->assertOk()
            ->assertJsonPath('categories', [
                'Bribery',
                'Hazard',
            ])
            ->assertJsonPath('divisions', [
                'Dhaka',
                'Sylhet',
            ]);
    }

    public function test_invalid_parameters_are_rejected(): void
    {
        $this->getJson(
            '/api/v1/public/reports?per_page=100'
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');

        $this->getJson(
            '/api/v1/public/reports'
            .'?from=2026-12-31&to=2026-01-01'
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');
    }
}
