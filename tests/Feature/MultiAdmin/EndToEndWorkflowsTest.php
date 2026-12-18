<?php

namespace Tests\Feature\MultiAdmin;

use App\Enums\ReportStatus;
use App\Models\Organization;
use App\Models\ReportEvidenceRequest;
use App\Models\ReportOrganizationAssignment;
use App\Services\AdminReportLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Evidence\Concerns\UsesEvidenceVault;
use Tests\TestCase;

/**
 * HTTP-level versions of browser workflows A–D from the specification.
 * They drive the real routes, middleware, CSRF-exempt test client, views and
 * the real encrypted Evidence Vault upload. (Real-browser Playwright runs were
 * not possible in the build sandbox; see docs/admin-impact-stories.)
 */
class EndToEndWorkflowsTest extends TestCase
{
    use Concerns, RefreshDatabase, UsesEvidenceVault;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->setUpEvidenceVault();
    }

    public function test_workflow_a_evidence_request_response_and_second_admin_verification(): void
    {
        $adminA = $this->admin('Workflow Admin A');
        $adminB = $this->admin('Workflow Admin B');
        $citizen = $this->citizen();
        $report = $this->reportFor($citizen);

        $this->actingAs($adminA)->get(route('admin.reports.show', $report))->assertOk()->assertSee('data-evidence-request-form', false);
        $this->post(route('admin.reports.evidence-requests.store', $report), [
            'title' => 'Photograph of the location', 'instructions' => 'Please upload a photograph of the location if available.',
            'review_revision' => $this->revision($report),
        ])->assertRedirect()->assertSessionHasNoErrors();

        // Citizen sees the application update.
        $this->actingAs($citizen)->get(route('reports.case', $report))->assertOk()
            ->assertSee('Photograph of the location')->assertSee(__('multi_admin.citizen.request_statuses.pending'));

        // Citizen uploads through the existing encrypted Evidence Vault.
        $this->post(route('evidence.store', $report), ['file' => $this->fakeImage(), 'idempotency_key' => (string) Str::uuid()])
            ->assertRedirect();
        $this->assertSame(1, $report->evidenceItems()->count());
        $request = ReportEvidenceRequest::query()->sole();
        $this->post(route('reports.evidence-requests.respond', [$report, $request]), ['version' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1, $request->fresh()->response_evidence_count);

        // Administrator B reviews and verifies.
        $this->actingAs($adminB)->get(route('admin.reports.show', $report))->assertOk()->assertSee(__('multi_admin.requests.statuses.responded'));
        $this->post(route('admin.reports.status', $report), ['status' => 'under_review', 'note' => 'Reviewed the uploaded photograph.', 'review_revision' => $this->revision($report)])->assertSessionHasNoErrors();
        $this->post(route('admin.reports.status', $report), ['status' => 'verified', 'note' => 'Photograph confirms the report.', 'review_revision' => $this->revision($report), 'structured_decision' => '1'])->assertSessionHasNoErrors();

        $this->actingAs($citizen)->get(route('reports.case', $report))->assertOk()->assertSee(__('cases.stages.verified'));
    }

    public function test_workflow_b_rejection_with_reason_visible_to_citizen(): void
    {
        $citizen = $this->citizen();
        $report = $this->reportFor($citizen);
        $this->actingAs($this->admin())->post(route('admin.reports.status', $report), [
            'status' => 'rejected', 'note' => 'We could not verify the location described.', 'structured_decision' => '1',
            'rejection_category' => 'unverifiable_information', 'internal_note' => 'PRIVATE-B-NOTE', 'review_revision' => $this->revision($report),
        ])->assertSessionHasNoErrors();

        $this->actingAs($citizen)->get(route('reports.case', $report))->assertOk()
            ->assertSee('We could not verify the location described.')->assertDontSee('PRIVATE-B-NOTE');
        $this->assertDatabaseHas('report_review_decisions', ['report_id' => $report->id, 'rejection_category' => 'unverifiable_information']);
    }

    public function test_workflow_c_assign_then_reassign_by_another_admin(): void
    {
        $report = $this->reportFor($this->citizen());
        $adminA = $this->admin('Admin A');
        $this->actingAs($adminA)->post(route('admin.reports.status', $report), ['status' => 'verified', 'note' => 'Verified for workflow C.', 'review_revision' => $this->revision($report)]);
        [$first, $second] = Organization::factory()->count(2)->create();

        $this->post(route('admin.reports.assignments.store', $report), ['organization' => $first->uuid, 'reason' => 'First responsible authority.', 'assignment_revision' => $this->assignmentRevision($report)])->assertSessionHasNoErrors();
        $assignment = ReportOrganizationAssignment::query()->sole();
        $this->actingAs($this->admin('Admin B'))->post(route('admin.reports.assignments.reassign', [$report, $assignment]), ['organization' => $second->uuid, 'reason' => 'District authority is responsible.', 'assignment_revision' => $this->assignmentRevision($report)])->assertSessionHasNoErrors();

        $history = ReportOrganizationAssignment::query()->orderBy('id')->get();
        $this->assertSame(['reassigned', 'assigned'], $history->pluck('status')->all());
        $this->get(route('admin.reports.show', $report))->assertOk()->assertSee($first->name)->assertSee($second->name);
    }

    public function test_workflow_d_outdated_rejection_is_blocked(): void
    {
        $report = $this->reportFor($this->citizen());
        $snapshot = $this->revision($report);
        $this->actingAs($this->admin('A'))->post(route('admin.reports.status', $report), ['status' => 'verified', 'note' => 'Admin A verifies.', 'review_revision' => $snapshot])->assertSessionHasNoErrors();
        $this->actingAs($this->admin('B'))->post(route('admin.reports.status', $report), ['status' => 'rejected', 'note' => 'Admin B outdated rejection.', 'review_revision' => $snapshot, 'structured_decision' => '1', 'rejection_category' => 'other'])
            ->assertSessionHasErrors(['status' => 'This report has been updated by another administrator. Please refresh the page to review the latest status.']);
        $this->assertSame(ReportStatus::Verified, $report->fresh()->status);
    }

    public function test_lifecycle_close_keeps_assignment_history(): void
    {
        $report = $this->reportFor($this->citizen(), ReportStatus::Verified);
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.reports.assignments.store', $report), ['organization' => Organization::factory()->create()->uuid, 'reason' => 'Responsible authority for closure test.', 'assignment_revision' => $this->assignmentRevision($report)]);
        $lifecycle = app(AdminReportLifecycleService::class);
        $lifecycle->transition($report->fresh(), $admin, ReportStatus::ActionTaken, 'Action recorded by authority.', $lifecycle->revision($report->fresh()));
        $this->assertSame(1, ReportOrganizationAssignment::query()->count());
        $this->get(route('admin.reports.show', $report))->assertOk();
    }
}
