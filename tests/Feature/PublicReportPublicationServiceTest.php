<?php

namespace Tests\Feature;

use App\Models\PublicCaseSummary;
use App\Services\PublicReportPublicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicReportPublicationServiceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function approvedData(string $reference): array
    {
        return [
            'reference' => $reference,
            'approval_status' => 'approved',
            'publication_requested' => true,
            'privacy_cleared' => true,
            'title' => 'Fictional Approved Safety Report',
            'summary' => 'A fictional public summary.',
            'category' => 'Hazard',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'institution_name' => 'Example Office',
            'incident_date' => '2026-11-15',

            // Sensitive fields must never be copied.
            'reporter_name' => 'Confidential Citizen',
            'reporter_phone' => 'PRIVATE-PHONE-123',
            'evidence_url' => 'https://example.test/private',
        ];
    }

    public function test_approved_report_becomes_public(): void
    {
        app(PublicReportPublicationService::class)
            ->sync($this->approvedData('TU-APP-001'));

        $this->assertDatabaseHas(
            'public_case_summaries',
            [
                'reference' => 'TU-APP-001',
                'approval_status' => 'approved',
                'visibility' => 'published',
            ]
        );

        $this->get('/public-reports/TU-APP-001')
            ->assertOk()
            ->assertSee('Fictional Approved Safety Report');

        $this->get('/api/v1/public/reports/TU-APP-001')
            ->assertOk();
    }

    public function test_pending_report_is_not_published(): void
    {
        $result = app(PublicReportPublicationService::class)
            ->sync([
                'reference' => 'TU-APP-002',
                'approval_status' => 'pending',
                'publication_requested' => false,
                'privacy_cleared' => false,
            ]);

        $this->assertNull($result);

        $this->assertDatabaseMissing(
            'public_case_summaries',
            ['reference' => 'TU-APP-002']
        );

        $this->get('/public-reports/TU-APP-002')
            ->assertNotFound();
    }

    public function test_uncleared_report_stays_private(): void
    {
        $data = $this->approvedData('TU-APP-003');

        $data['privacy_cleared'] = false;

        app(PublicReportPublicationService::class)
            ->sync($data);

        $this->get('/public-reports/TU-APP-003')
            ->assertNotFound();

        $this->assertDatabaseMissing(
            'public_case_summaries',
            ['reference' => 'TU-APP-003']
        );
    }

    public function test_revoked_approval_hides_public_report(): void
    {
        $service = app(PublicReportPublicationService::class);

        $service->sync($this->approvedData('TU-APP-004'));

        $this->get('/public-reports/TU-APP-004')
            ->assertOk();

        $service->sync([
            'reference' => 'TU-APP-004',
            'approval_status' => 'rejected',
            'publication_requested' => false,
            'privacy_cleared' => false,
        ]);

        $this->assertDatabaseHas(
            'public_case_summaries',
            [
                'reference' => 'TU-APP-004',
                'approval_status' => 'rejected',
                'visibility' => 'hidden',
                'published_at' => null,
            ]
        );

        $this->get('/public-reports/TU-APP-004')
            ->assertNotFound();

        $this->get('/api/v1/public/reports/TU-APP-004')
            ->assertNotFound();
    }

    public function test_resynchronization_does_not_duplicate(): void
    {
        $service = app(PublicReportPublicationService::class);

        $first = $service->sync(
            $this->approvedData('TU-APP-005')
        );

        $second = $service->sync(
            $this->approvedData('TU-APP-005')
        );

        $this->assertNotNull($first);
        $this->assertNotNull($second);

        $this->assertSame($first->id, $second->id);

        $this->assertEquals(
            $first->published_at,
            $second->published_at
        );

        $this->assertSame(
            1,
            PublicCaseSummary::where(
                'reference',
                'TU-APP-005'
            )->count()
        );
    }

    public function test_private_fields_are_not_copied(): void
    {
        $report = app(PublicReportPublicationService::class)
            ->sync($this->approvedData('TU-APP-006'));

        $this->assertNotNull($report);

        $attributes = $report->getAttributes();

        $this->assertArrayNotHasKey(
            'reporter_name',
            $attributes
        );

        $this->assertArrayNotHasKey(
            'reporter_phone',
            $attributes
        );

        $this->assertArrayNotHasKey(
            'evidence_url',
            $attributes
        );

        $this->get('/public-reports/TU-APP-006')
            ->assertOk()
            ->assertDontSee('Confidential Citizen')
            ->assertDontSee('PRIVATE-PHONE-123')
            ->assertDontSee('example.test/private');
    }
}
