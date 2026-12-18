<?php

namespace Tests\Feature\MultiAdmin;

use App\Enums\ReportStatus;
use App\Models\AdminAuditEvent;
use App\Models\EvidenceItem;
use App\Models\ReportEvidenceRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EvidenceRequestWorkflowTest extends TestCase
{
    use Concerns, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMultiAdmin();
    }

    private function requestPayload($report, array $overrides = []): array
    {
        return array_merge([
            'title' => 'Payment receipt needed',
            'instructions' => 'Please provide any available payment receipt or supporting photograph.',
            'internal_note' => 'PRIVATE-ADMIN-NOTE: check against the fictional office ledger.',
            'review_revision' => $this->revision($report),
        ], $overrides);
    }

    public function test_admin_requests_evidence_and_report_moves_to_needs_info(): void
    {
        $admin = $this->admin();
        $report = $this->reportFor($this->citizen());

        $this->actingAs($admin)->post(route('admin.reports.evidence-requests.store', $report), $this->requestPayload($report))
            ->assertRedirect()->assertSessionHasNoErrors();

        $report->refresh();
        $this->assertSame(ReportStatus::NeedsInfo, $report->status);
        $request = ReportEvidenceRequest::query()->sole();
        $this->assertSame('pending', $request->status);
        $this->assertSame($admin->id, $request->requested_by);
        $this->assertSame($report->id, $request->active_lock);
        $this->assertDatabaseHas('report_status_histories', ['report_id' => $report->id, 'to_status' => 'needs_info', 'changed_by' => $admin->id]);
        $this->assertTrue(AdminAuditEvent::query()->where('action', 'evidence_request.created')->exists());
    }

    public function test_duplicate_open_requests_and_stale_forms_are_rejected(): void
    {
        $admin = $this->admin();
        $report = $this->reportFor($this->citizen());
        $payload = $this->requestPayload($report);

        $this->actingAs($admin)->post(route('admin.reports.evidence-requests.store', $report), $payload)->assertSessionHasNoErrors();
        // Same (now outdated) form submitted again by a second administrator.
        $this->actingAs($this->admin('Admin B'))->post(route('admin.reports.evidence-requests.store', $report), $payload)
            ->assertSessionHasErrors(['title' => __('multi_admin.stale')]);

        $this->assertSame(1, ReportEvidenceRequest::query()->count());
    }

    public function test_evidence_cannot_be_requested_outside_review(): void
    {
        $report = $this->reportFor($this->citizen(), ReportStatus::Verified);
        $this->actingAs($this->admin())->post(route('admin.reports.evidence-requests.store', $report), $this->requestPayload($report))
            ->assertSessionHasErrors('title');
        $this->assertSame(0, ReportEvidenceRequest::query()->count());
    }

    public function test_citizens_cannot_create_requests(): void
    {
        $citizen = $this->citizen();
        $report = $this->reportFor($citizen);
        $this->actingAs($citizen)->post(route('admin.reports.evidence-requests.store', $report), $this->requestPayload($report))
            ->assertForbidden();
    }

    public function test_citizen_sees_request_and_responds_without_seeing_internal_note(): void
    {
        $admin = $this->admin();
        $citizen = $this->citizen();
        $report = $this->reportFor($citizen);
        $this->actingAs($admin)->post(route('admin.reports.evidence-requests.store', $report), $this->requestPayload($report));
        $request = ReportEvidenceRequest::query()->sole();

        $page = $this->actingAs($citizen)->get(route('reports.case', $report))->assertOk();
        $page->assertSee('Payment receipt needed')->assertSee('data-evidence-response-form', false)
            ->assertDontSee('PRIVATE-ADMIN-NOTE');

        // Text-free response is refused until a file exists in the vault.
        $this->post(route('reports.evidence-requests.respond', [$report, $request]), ['version' => 1])
            ->assertSessionHasErrors('response_text');

        EvidenceItem::factory()->forReport($report)->create();
        $this->post(route('reports.evidence-requests.respond', [$report, $request]), [
            'response_text' => 'I uploaded the fictional receipt photo to the vault.', 'version' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $request->refresh();
        $this->assertSame('responded', $request->status);
        $this->assertSame(1, $request->response_evidence_count);
        // A response never verifies the report automatically.
        $this->assertSame(ReportStatus::NeedsInfo, $report->fresh()->status);

        // Replaying the old form does not create another change.
        $this->post(route('reports.evidence-requests.respond', [$report, $request]), [
            'response_text' => 'Duplicate submission of the same form.', 'version' => 1,
        ])->assertSessionHasErrors('response_text');
        $this->assertSame(2, $request->fresh()->version);
    }

    public function test_other_citizens_cannot_respond_or_view(): void
    {
        $admin = $this->admin();
        $report = $this->reportFor($this->citizen());
        $this->actingAs($admin)->post(route('admin.reports.evidence-requests.store', $report), $this->requestPayload($report));
        $request = ReportEvidenceRequest::query()->sole();

        $intruder = $this->citizen();
        $this->actingAs($intruder)->get(route('reports.case', $report))->assertForbidden();
        $this->actingAs($intruder)->post(route('reports.evidence-requests.respond', [$report, $request]), [
            'response_text' => 'Trying to answer someone else\'s request.', 'version' => 1,
        ])->assertForbidden();
        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_resuming_review_marks_request_reviewed_and_second_admin_can_verify(): void
    {
        $adminA = $this->admin('Admin A');
        $adminB = $this->admin('Admin B');
        $citizen = $this->citizen();
        $report = $this->reportFor($citizen);
        $this->actingAs($adminA)->post(route('admin.reports.evidence-requests.store', $report), $this->requestPayload($report));
        $request = ReportEvidenceRequest::query()->sole();
        $this->actingAs($citizen)->post(route('reports.evidence-requests.respond', [$report, $request]), ['response_text' => 'Here is more fictional detail.', 'version' => 1]);

        $this->actingAs($adminB)->post(route('admin.reports.status', $report), [
            'status' => 'under_review', 'note' => 'Reviewed the citizen response and resumed.', 'review_revision' => $this->revision($report),
        ])->assertSessionHasNoErrors();
        $request->refresh();
        $this->assertSame('reviewed', $request->status);
        $this->assertNull($request->active_lock);
        $this->assertSame($adminB->id, $request->closed_by);

        $this->actingAs($adminB)->post(route('admin.reports.status', $report), [
            'status' => 'verified', 'note' => 'Evidence is consistent with the report.', 'review_revision' => $this->revision($report),
        ])->assertSessionHasNoErrors();
        $this->assertSame(ReportStatus::Verified, $report->fresh()->status);
        $this->actingAs($citizen)->get(route('reports.case', $report))->assertOk()->assertSee(__('multi_admin.citizen.request_statuses.reviewed'));
    }

    public function test_admin_can_cancel_open_request_with_reason(): void
    {
        $admin = $this->admin();
        $report = $this->reportFor($this->citizen());
        $this->actingAs($admin)->post(route('admin.reports.evidence-requests.store', $report), $this->requestPayload($report));
        $request = ReportEvidenceRequest::query()->sole();

        $this->post(route('admin.reports.evidence-requests.cancel', [$report, $request]), ['reason' => 'short', 'version' => 1])
            ->assertSessionHasErrors('reason');
        $this->post(route('admin.reports.evidence-requests.cancel', [$report, $request]), ['reason' => 'Information already obtained elsewhere.', 'version' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $request->fresh()->status);
        $this->assertTrue(AdminAuditEvent::query()->where('action', 'evidence_request.cancelled')->exists());
        // Stale second cancellation.
        $this->post(route('admin.reports.evidence-requests.cancel', [$report, $request]), ['reason' => 'Information already obtained elsewhere.', 'version' => 1])
            ->assertSessionHasErrors(['reason' => __('multi_admin.stale')]);
    }

    public function test_admin_report_page_shows_workflow_sections_and_internal_note(): void
    {
        $admin = $this->admin();
        $report = $this->reportFor($this->citizen());
        $this->actingAs($admin)->post(route('admin.reports.evidence-requests.store', $report), $this->requestPayload($report));

        $this->get(route('admin.reports.show', $report))->assertOk()
            ->assertSee('id="evidence-requests"', false)
            ->assertSee('id="organization-assignment"', false)
            ->assertSee('id="audit-history"', false)
            ->assertSee('PRIVATE-ADMIN-NOTE');
    }
}
