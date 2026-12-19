<?php

namespace Tests\Feature\Admin;

use App\Enums\ReportStatus;
use App\Models\AdminAuditEvent;
use App\Models\PublicationReview;
use App\Models\PublicCaseSummary;
use App\Models\Report;
use App\Models\User;
use App\Services\AdminPublicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicationSimplificationTest extends TestCase
{
    use RefreshDatabase;

    private function publicFields(): array
    {
        return [
            'title' => 'Fictional public concern',
            'summary' => 'A neutral fictional summary with no personal data.',
            'category' => 'Hazard',
            'division' => 'Dhaka',
            'district' => null,
            'institution_name' => null,
            'incident_date' => '2026-12-01',
        ];
    }

    private function decision(Report $report, User $admin, string $action, array $fields = []): PublicationReview
    {
        return app(AdminPublicationService::class)->handle($report, $admin, $action, [
            'reason' => 'A fictional administrative publication test.',
            'confirmation' => '1',
            ...$fields,
        ], PublicationReview::query()->where('report_id', $report->id)->value('version') ?? 0);
    }

    private function publishedFixture(): array
    {
        $admin = User::factory()->admin()->create();
        $report = Report::factory()->submitted()->create(['status' => ReportStatus::Verified]);
        $this->decision($report, $admin, 'save_draft', $this->publicFields());
        $this->decision($report, $admin, 'authorize', [
            'authorization_basis' => 'Fictional written permission for a synthetic QA report.',
        ]);
        $this->decision($report, $admin, 'clear_privacy');
        $this->decision($report, $admin, 'approve');
        $this->decision($report, $admin, 'publish');

        return [$report, $admin];
    }

    public function test_safe_suggestions_do_not_copy_private_report_text(): void
    {
        $report = Report::factory()->submitted()->create([
            'status' => ReportStatus::Verified,
            'title' => 'PRIVATE-REPORT-TITLE',
            'description' => 'PRIVATE-REPORT-DESCRIPTION',
            'institution_name' => 'PRIVATE-INSTITUTION-NAME',
            'category' => 'Hazard',
            'division' => 'Dhaka',
        ]);

        $suggested = app(AdminPublicationService::class)->suggestedDraft($report);
        $this->assertSame('Hazard', $suggested['category']);
        $this->assertSame('Dhaka', $suggested['division']);
        $this->assertNull($suggested['institution_name']);
        $this->assertNull($suggested['district']);
        $this->assertStringNotContainsString('PRIVATE-', json_encode($suggested));

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.publication.show', $report))
            ->assertOk()
            ->assertSee('id="suggest-safe-public-draft"', false)
            ->assertDontSee('PRIVATE-REPORT-DESCRIPTION');
        $this->assertDatabaseCount('publication_reviews', 0);
    }

    public function test_identical_public_draft_save_does_not_reset_publication(): void
    {
        [$report, $admin] = $this->publishedFixture();
        $previous = $report->publicationReview()->firstOrFail();
        $previousVersion = $previous->version;
        $previousAuditCount = AdminAuditEvent::count();
        $publishedAt = PublicCaseSummary::where('reference', $report->reference)->firstOrFail()->published_at;

        $same = $this->decision($report, $admin, 'save_draft', $this->publicFields());

        $this->assertSame($previousVersion, $same->version);
        $this->assertSame('approved', $same->approval_status);
        $this->assertTrue($same->privacy_cleared);
        $this->assertSame($previousAuditCount, AdminAuditEvent::count());
        $public = PublicCaseSummary::where('reference', $report->reference)->firstOrFail();
        $this->assertSame('published', $public->visibility);
        $this->assertTrue($publishedAt->equalTo($public->published_at));
    }

    public function test_identical_authorization_does_not_reset_clearance_or_approval(): void
    {
        [$report, $admin] = $this->publishedFixture();
        $before = $report->publicationReview()->firstOrFail();
        $auditCount = AdminAuditEvent::count();

        $same = $this->decision($report, $admin, 'authorize', [
            'authorization_basis' => 'Fictional written permission for a synthetic QA report.',
        ]);

        $this->assertSame($before->version, $same->version);
        $this->assertTrue($same->privacy_cleared);
        $this->assertSame('approved', $same->approval_status);
        $this->assertSame($auditCount, AdminAuditEvent::count());
        $this->assertDatabaseHas('public_case_summaries', [
            'reference' => $report->reference,
            'visibility' => 'published',
        ]);
    }

    public function test_real_draft_change_hides_publication_and_requires_new_approval(): void
    {
        [$report, $admin] = $this->publishedFixture();
        $before = $report->publicationReview()->firstOrFail()->version;

        $updated = $this->decision($report, $admin, 'save_draft', [
            ...$this->publicFields(),
            'summary' => 'A revised fictional public summary requiring renewed review.',
        ]);

        $this->assertSame($before + 1, $updated->version);
        $this->assertFalse($updated->privacy_cleared);
        $this->assertSame('pending', $updated->approval_status);
        $this->assertDatabaseHas('public_case_summaries', [
            'reference' => $report->reference,
            'visibility' => 'hidden',
        ]);
        $this->assertDatabaseHas('admin_audit_events', [
            'report_id' => $report->id,
            'action' => 'publication.hidden',
        ]);
    }
}
