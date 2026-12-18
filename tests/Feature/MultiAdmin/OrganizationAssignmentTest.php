<?php

namespace Tests\Feature\MultiAdmin;

use App\Enums\ReportStatus;
use App\Models\AdminAuditEvent;
use App\Models\Organization;
use App\Models\ReportOrganizationAssignment as Assignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationAssignmentTest extends TestCase
{
    use Concerns, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMultiAdmin();
    }

    private function assign($report, Organization $organization, array $extra = [])
    {
        return $this->post(route('admin.reports.assignments.store', $report), array_merge([
            'organization' => $organization->uuid,
            'reason' => 'PRIVATE-REASON: matches the fictional authority remit.',
            'public_note' => 'Your case was referred for follow-up.',
            'assignment_revision' => $this->assignmentRevision($report),
        ], $extra));
    }

    public function test_assign_reassign_and_history_across_two_admins(): void
    {
        $adminA = $this->admin('Admin A');
        $adminB = $this->admin('Admin B');
        $citizen = $this->citizen();
        $report = $this->reportFor($citizen, ReportStatus::Verified);
        $first = Organization::factory()->create();
        $second = Organization::factory()->create();
        $institutionId = $report->institution_id;

        $this->actingAs($adminA);
        $this->assign($report, $first)->assertSessionHasNoErrors();
        $assignment = Assignment::query()->sole();
        $this->assertSame('assigned', $assignment->status);
        $this->assertSame($adminA->id, $assignment->assigned_by);

        $this->actingAs($adminB)->post(route('admin.reports.assignments.reassign', [$report, $assignment]), [
            'organization' => $second->uuid,
            'reason' => 'Responsibility belongs to the district authority.',
            'public_note' => 'Your case was referred for follow-up.',
            'assignment_revision' => $this->assignmentRevision($report),
        ])->assertSessionHasNoErrors();

        $this->assertSame('reassigned', $assignment->fresh()->status);
        $active = $report->fresh()->activeAssignment;
        $this->assertTrue($active->organization->is($second));
        $this->assertSame($adminB->id, $active->assigned_by);
        $this->assertSame(2, Assignment::query()->count());
        $this->assertSame(1, Assignment::query()->whereNotNull('active_lock')->count());
        // The reported institution is never overwritten by an assignment.
        $this->assertSame($institutionId, $report->fresh()->institution_id);
        $this->assertTrue(AdminAuditEvent::query()->where('action', 'assignment.reassigned')->where('actor_id', $adminB->id)->exists());

        $page = $this->actingAs($citizen)->get(route('reports.case', $report))->assertOk();
        $page->assertSee($second->name)->assertSee('Your case was referred for follow-up.')
            ->assertDontSee('PRIVATE-REASON')->assertDontSee($second->contact_email);
    }

    public function test_conflicting_assignment_and_stale_forms_are_prevented(): void
    {
        $report = $this->reportFor($this->citizen(), ReportStatus::Verified);
        $organization = Organization::factory()->create();
        $revision = $this->assignmentRevision($report);

        $this->actingAs($this->admin('Admin A'))->post(route('admin.reports.assignments.store', $report), [
            'organization' => $organization->uuid, 'reason' => 'First administrator assignment.', 'assignment_revision' => $revision,
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->admin('Admin B'))->post(route('admin.reports.assignments.store', $report), [
            'organization' => Organization::factory()->create()->uuid, 'reason' => 'Second administrator, outdated page.', 'assignment_revision' => $revision,
        ])->assertSessionHasErrors(['organization' => __('multi_admin.stale')]);

        $this->assertSame(1, Assignment::query()->count());
    }

    public function test_inactive_organizations_and_ineligible_reports_are_rejected(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $verified = $this->reportFor($this->citizen(), ReportStatus::Verified);
        $this->assign($verified, Organization::factory()->inactive()->create())->assertSessionHasErrors('organization');

        $underReview = $this->reportFor($this->citizen());
        $this->assign($underReview, Organization::factory()->create())->assertSessionHasErrors('organization');
        $this->assertSame(0, Assignment::query()->count());
    }

    public function test_progress_updates_and_completion(): void
    {
        $citizen = $this->citizen();
        $report = $this->reportFor($citizen, ReportStatus::ActionTaken);
        $this->actingAs($this->admin());
        $this->assign($report, Organization::factory()->create());
        $assignment = Assignment::query()->sole();

        $this->post(route('admin.reports.assignments.progress', [$report, $assignment]), [
            'progress_status' => 'in_progress', 'note' => 'PRIVATE-PROGRESS internal call scheduled.', 'assignment_revision' => $this->assignmentRevision($report),
        ])->assertSessionHasNoErrors();
        $this->post(route('admin.reports.assignments.progress', [$report, $assignment]), [
            'progress_status' => 'completed', 'note' => 'The authority confirmed the repair was completed.', 'visible_to_citizen' => '1',
            'assignment_revision' => $this->assignmentRevision($report),
        ])->assertSessionHasNoErrors();

        $assignment->refresh();
        $this->assertSame('completed', $assignment->status);
        $this->assertNull($assignment->active_lock);
        $this->actingAs($citizen)->get(route('reports.case', $report))
            ->assertSee('The authority confirmed the repair was completed.')->assertDontSee('PRIVATE-PROGRESS');
    }

    public function test_cancel_assignment_and_citizens_are_forbidden(): void
    {
        $citizen = $this->citizen();
        $report = $this->reportFor($citizen, ReportStatus::Verified);
        $organization = Organization::factory()->create();

        $this->actingAs($citizen)->post(route('admin.reports.assignments.store', $report), [
            'organization' => $organization->uuid, 'reason' => 'Citizen trying to assign.', 'assignment_revision' => $this->assignmentRevision($report),
        ])->assertForbidden();

        $this->actingAs($this->admin());
        $this->assign($report, $organization);
        $assignment = Assignment::query()->sole();
        $this->post(route('admin.reports.assignments.cancel', [$report, $assignment]), [
            'reason' => 'Assigned in error; will reassess.', 'assignment_revision' => $this->assignmentRevision($report),
        ])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $assignment->fresh()->status);
        $this->assertNull($report->fresh()->activeAssignment);
    }

    public function test_deactivating_organization_preserves_history(): void
    {
        $admin = $this->admin();
        $report = $this->reportFor($this->citizen(), ReportStatus::Verified);
        $organization = Organization::factory()->create();
        $this->actingAs($admin);
        $this->assign($report, $organization);

        $this->post(route('admin.organizations.status', $organization), ['active' => 0, 'version' => 1])->assertSessionHasNoErrors();
        $this->assertFalse($organization->fresh()->is_active);
        $this->assertSame(1, Assignment::query()->where('organization_id', $organization->id)->count());
    }
}
