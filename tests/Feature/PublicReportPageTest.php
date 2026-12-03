<?php

namespace Tests\Feature;

use App\Models\PublicCaseSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicReportPageTest extends TestCase
{
    use RefreshDatabase;

    private function createReport(
        string $reference,
        array $attributes = []
    ): PublicCaseSummary {
        return PublicCaseSummary::create(array_merge([
            'reference' => $reference,
            'title' => 'Fictional Public Report',
            'summary' => 'Fictional report for testing.',
            'category' => 'Hazard',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'incident_date' => now()->subDays(5)->toDateString(),
            'approval_status' => 'approved',
            'visibility' => 'published',
            'published_at' => now()->subDay(),
        ], $attributes));
    }

    public function test_guest_can_view_public_directory(): void
    {
        $this->createReport('TU-WEB-001', [
            'title' => 'Visible Road Hazard',
        ]);

        $this->createReport('TU-WEB-002', [
            'title' => 'Hidden Private Report',
            'approval_status' => 'pending',
            'visibility' => 'hidden',
            'published_at' => null,
        ]);

        $this->get('/public-reports')
            ->assertOk()
            ->assertSee('Visible Road Hazard')
            ->assertDontSee('Hidden Private Report');
    }

    public function test_search_and_filters_work(): void
    {
        $this->createReport('TU-WEB-003', [
            'title' => 'Fictional Road Hazard',
            'category' => 'Hazard',
            'division' => 'Dhaka',
        ]);

        $this->createReport('TU-WEB-004', [
            'title' => 'Fictional Service Complaint',
            'category' => 'Bribery',
            'division' => 'Sylhet',
        ]);

        $this->get(
            '/public-reports?search=Road'
            .'&category=Hazard&division=Dhaka'
        )
            ->assertOk()
            ->assertSee('Fictional Road Hazard')
            ->assertDontSee('Fictional Service Complaint');
    }

    public function test_pagination_links_are_available(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->createReport(
                'TU-WEB-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                ['title' => "Sample Report {$i}"]
            );
        }

        $this->get('/public-reports')
            ->assertOk()
            ->assertSee('page=2');
    }

    public function test_invalid_date_range_is_rejected(): void
    {
        $this->from('/public-reports')
            ->get(
                '/public-reports'
                .'?from=2026-12-31&to=2026-01-01'
            )
            ->assertRedirect('/public-reports')
            ->assertSessionHasErrors('to');
    }

    public function test_guest_can_view_public_report_details(): void
    {
        $this->createReport('TU-WEB-101', [
            'title' => 'Fictional Public Safety Case',
            'division' => 'Dhaka',
        ]);

        $this->get('/public-reports/TU-WEB-101')
            ->assertOk()
            ->assertSee('Fictional Public Safety Case')
            ->assertSee('TU-WEB-101')
            ->assertSee('Incident Summary')
            ->assertSee('Back to All Reports');
    }

    public function test_pending_and_hidden_report_details_return_404(): void
    {
        $this->createReport('TU-WEB-102', [
            'title' => 'Private Pending Case',
            'approval_status' => 'pending',
            'visibility' => 'hidden',
            'published_at' => null,
        ]);

        $this->createReport('TU-WEB-103', [
            'title' => 'Future Publication',
            'published_at' => now()->addDay(),
        ]);

        $this->get('/public-reports/TU-WEB-102')
            ->assertNotFound();

        $this->get('/public-reports/TU-WEB-103')
            ->assertNotFound();
    }

    public function test_unknown_report_returns_404(): void
    {
        $this->get('/public-reports/TU-UNKNOWN-999')
            ->assertNotFound();
    }
}
