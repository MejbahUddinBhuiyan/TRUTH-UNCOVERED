<?php

namespace Tests\Feature\MultiAdmin;

use App\Enums\ReportStatus;
use App\Models\Organization;
use App\Models\Report;
use App\Models\ReportReviewDecision;
use App\Services\MultiAdmin\OrganizationAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminQueueAndDecisionTest extends TestCase
{
    use Concerns, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMultiAdmin();
    }

    public function test_concurrent_admins_cannot_overwrite_each_other(): void
    {
        $report = $this->reportFor($this->citizen());
        $snapshot = $this->revision($report); // both admins opened the same page

        $this->actingAs($this->admin('Admin A'))->post(route('admin.reports.status', $report), [
            'status' => 'verified', 'note' => 'Evidence supports the report.', 'review_revision' => $snapshot,
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->admin('Admin B'))->post(route('admin.reports.status', $report), [
            'status' => 'rejected', 'note' => 'Outdated rejection attempt.', 'review_revision' => $snapshot,
            'structured_decision' => '1', 'rejection_category' => 'insufficient_evidence',
        ])->assertSessionHasErrors(['status' => __('multi_admin.stale')]);

        $this->assertSame(ReportStatus::Verified, $report->fresh()->status);
        $this->assertSame(1, ReportReviewDecision::query()->count());
    }

    public function test_rejection_requires_category_and_keeps_internal_note_private(): void
    {
        $citizen = $this->citizen();
        $report = $this->reportFor($citizen);
        $this->actingAs($this->admin());

        $base = ['status' => 'rejected', 'note' => 'We could not verify the details provided.', 'structured_decision' => '1'];
        $this->post(route('admin.reports.status', $report), $base + ['review_revision' => $this->revision($report)])
            ->assertSessionHasErrors('rejection_category');
        $this->post(route('admin.reports.status', $report), array_merge($base, ['review_revision' => $this->revision($report), 'note' => 'short', 'rejection_category' => 'other']))
            ->assertSessionHasErrors('note');

        $this->post(route('admin.reports.status', $report), $base + [
            'review_revision' => $this->revision($report), 'rejection_category' => 'unverifiable_information',
            'internal_note' => 'PRIVATE-REJECTION-NOTE',
        ])->assertSessionHasNoErrors();

        $decision = ReportReviewDecision::query()->sole();
        $this->assertSame('unverifiable_information', $decision->rejection_category);
        $this->assertSame(ReportStatus::Rejected, $report->fresh()->status);

        $this->actingAs($citizen)->get(route('reports.case', $report))->assertOk()
            ->assertSee('We could not verify the details provided.')->assertDontSee('PRIVATE-REJECTION-NOTE');
    }

    public function test_verification_does_not_publish_anything(): void
    {
        $report = $this->reportFor($this->citizen());
        $this->actingAs($this->admin())->post(route('admin.reports.status', $report), [
            'status' => 'verified', 'note' => 'Evidence supports the report.', 'review_revision' => $this->revision($report),
        ]);
        $this->assertDatabaseCount('public_case_summaries', 0);
        $this->get(route('public-reports.index'))->assertDontSee($report->title);
    }

    public function test_extended_filters_and_selected_indicators(): void
    {
        $admin = $this->admin();
        $matching = Report::factory()->underReview('TU-REP-2026-111111')->create(['title' => 'Fictional broken streetlight', 'district' => 'Sylhet', 'division' => 'Sylhet', 'status' => ReportStatus::Verified]);
        $other = Report::factory()->underReview('TU-REP-2026-222222')->create(['title' => 'Fictional water leak', 'district' => 'Khulna', 'division' => 'Khulna']);
        $organization = Organization::factory()->create();
        app(OrganizationAssignmentService::class)->assign($matching, $admin, $organization, 'Fictional assignment reason.', null, null, $this->assignmentRevision($matching));

        $this->actingAs($admin);
        $this->get(route('admin.reports.index', ['reference' => '111111']))->assertSee('Fictional broken streetlight')->assertDontSee('Fictional water leak');
        $this->get(route('admin.reports.index', ['title' => 'water']))->assertSee('Fictional water leak')->assertDontSee('Fictional broken streetlight');
        $this->get(route('admin.reports.index', ['district' => 'Sylhet']))->assertSee('Fictional broken streetlight')->assertDontSee('Fictional water leak');
        $response = $this->get(route('admin.reports.index', ['organization' => $organization->uuid]))
            ->assertSee('Fictional broken streetlight')->assertDontSee('Fictional water leak');
        $response->assertSee('data-active-filters', false);
        $this->get(route('admin.reports.index', ['assignment' => 'unassigned']))->assertSee('Fictional water leak')->assertDontSee('Fictional broken streetlight');
        $this->get(route('admin.reports.index', ['date_from' => now()->addDay()->toDateString()]))->assertDontSee('Fictional water leak');
        $this->get(route('admin.reports.index', ['date_from' => '2026-12-10', 'date_to' => '2026-12-01']))->assertSessionHasErrors('date_to');
        $this->get(route('admin.reports.index', ['evidence_request' => 'bogus']))->assertSessionHasErrors('evidence_request');
    }

    public function test_dashboard_cards_use_database_values(): void
    {
        $admin = $this->admin();
        $report = $this->reportFor($this->citizen(), ReportStatus::Verified);
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('data-workflow-stat="verified_unassigned"', false);
        $stats = collect($this->get(route('admin.dashboard'))->viewData('workflowStats'))->keyBy(0);
        $this->assertSame(1, $stats['verified_unassigned'][1]);
        $this->assertSame(0, $stats['assigned_cases'][1]);
    }

    public function test_multiple_admins_are_attributed_individually_in_the_audit_log(): void
    {
        $adminA = $this->admin('Fictional Admin Alpha');
        $adminB = $this->admin('Fictional Admin Beta');
        $report = $this->reportFor($this->citizen(), ReportStatus::Submitted);
        $this->actingAs($adminA)->post(route('admin.reports.status', $report), ['status' => 'under_review', 'note' => 'Starting the fictional review.', 'review_revision' => $this->revision($report)]);
        $this->actingAs($adminB)->post(route('admin.reports.status', $report), ['status' => 'verified', 'note' => 'Verified by the second admin.', 'review_revision' => $this->revision($report)]);

        $page = $this->actingAs($adminA)->get(route('admin.reports.show', $report))->assertOk();
        $page->assertSee('Fictional Admin Alpha')->assertSee('Fictional Admin Beta');
        $this->assertDatabaseHas('report_status_histories', ['report_id' => $report->id, 'changed_by' => $adminA->id, 'to_status' => 'under_review']);
        $this->assertDatabaseHas('report_status_histories', ['report_id' => $report->id, 'changed_by' => $adminB->id, 'to_status' => 'verified']);
    }
}
