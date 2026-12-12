<?php

namespace Tests\Feature\Moderation;

use App\Enums\FlagReason;
use App\Enums\ModerationAction;
use App\Enums\ModerationPriority;
use App\Enums\ModerationStatus;
use App\Enums\ModerationVisibility;
use App\Enums\ReportStatus;
use App\Models\EvidenceItem;
use App\Models\Institution;
use App\Models\ModerationCase;
use App\Models\PublicCaseSummary;
use App\Models\Report;
use App\Models\ReportFlag;
use App\Models\User;
use App\Notifications\Moderation\ModerationOutcomeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminModerationAndVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function createQueuedReportCase(
        ?User $author = null,
        ModerationStatus $status = ModerationStatus::PendingReview,
        bool $isPublished = true
    ): array {
        $author ??= User::factory()->create();
        $institution = Institution::factory()->create();

        $report = Report::factory()->submitted()->create([
            'user_id' => $author->id,
            'institution_id' => $institution->id,
            'status' => ReportStatus::Verified->value,
            'title' => 'Fictional Bribery Report Visible In Directory',
        ]);

        $summary = PublicCaseSummary::create([
            'reference' => $report->reference,
            'title' => $report->title,
            'summary' => 'Fictional sanitized summary for visibility testing.',
            'category' => $report->category->value,
            'division' => $report->division,
            'district' => $report->district,
            'incident_date' => $report->incident_date,
            'approval_status' => $isPublished ? 'approved' : 'pending',
            'visibility' => $isPublished ? 'published' : 'hidden',
            'published_at' => $isPublished ? now() : null,
        ]);

        $case = ModerationCase::factory()->create([
            'report_id' => $report->id,
            'status' => $status->value,
            'priority' => ModerationPriority::High->value,
            'eligible_flag_count' => 4,
            'threshold_at_creation' => 3,
        ]);

        $flaggers = User::factory()->count(4)->create();
        foreach ($flaggers as $flagger) {
            ReportFlag::factory()->create([
                'report_id' => $report->id,
                'moderation_case_id' => $case->id,
                'flagged_by_user_id' => $flagger->id,
                'reason' => FlagReason::SuspectedFalseInformation->value,
                'active_lock_token' => ReportFlag::lockTokenFor($report->id, $flagger->id),
            ]);
        }

        return compact('author', 'report', 'summary', 'case');
    }

    public function test_admin_moderation_workspace_and_api_deny_guests_and_non_admin_citizens(): void
    {
        ['case' => $case] = $this->createQueuedReportCase();
        $citizen = User::factory()->create(['is_admin' => false]);

        $this->get(route('admin.moderation.dashboard'))->assertRedirect(route('login'));
        $this->get(route('admin.moderation.queue'))->assertRedirect(route('login'));
        $this->get(route('admin.moderation.cases.show', $case))->assertRedirect(route('login'));

        $this->actingAs($citizen)->get(route('admin.moderation.dashboard'))->assertForbidden();
        $this->actingAs($citizen)->get(route('admin.moderation.queue'))->assertForbidden();
        $this->actingAs($citizen)->get(route('admin.moderation.cases.show', $case))->assertForbidden();
        $this->actingAs($citizen)->post(route('admin.moderation.cases.decide', $case), [
            'action' => ModerationAction::HideReport->value,
            'reason' => 'Unauthorized attempt should be blocked cleanly.',
            'version' => $case->version,
        ])->assertForbidden();

        Sanctum::actingAs($citizen);
        $this->getJson(route('api.v1.admin.moderation.queue'))->assertForbidden();
    }

    public function test_admin_dashboard_filters_and_case_review_work_and_reject_stale_versions_or_short_reasons(): void
    {
        $admin = User::factory()->admin()->create();
        ['report' => $report, 'case' => $case] = $this->createQueuedReportCase();

        $this->actingAs($admin)
            ->get(route('admin.moderation.dashboard'))
            ->assertOk()
            ->assertSee(__('admin.nav.moderation'))
            ->assertSee($report->reference);

        $this->actingAs($admin)
            ->get(route('admin.moderation.queue', ['search' => $report->reference, 'priority' => 'high']))
            ->assertOk()
            ->assertSee($report->title);

        $this->actingAs($admin)
            ->post(route('admin.moderation.cases.start-review', $case), [
                'version' => $case->version,
            ])
            ->assertRedirect(route('admin.moderation.cases.show', $case));

        $case->refresh();
        $this->assertSame(ModerationStatus::UnderReview, $case->status);
        $this->assertSame(2, $case->version);

        // Short reason rejected with validation error.
        $this->actingAs($admin)
            ->from(route('admin.moderation.cases.show', $case))
            ->post(route('admin.moderation.cases.decide', $case), [
                'action' => ModerationAction::HideReport->value,
                'reason' => 'Too short',
                'version' => $case->version,
            ])
            ->assertSessionHasErrors('reason');

        // Stale optimistic lock version rejected with 409/error without modifying report.
        Sanctum::actingAs($admin);
        $this->postJson(route('api.v1.admin.moderation.cases.decide', $case), [
            'action' => ModerationAction::HideReport->value,
            'reason' => 'Valid explanation submitted against a stale version.',
            'version' => 1,
        ])->assertConflict()->assertJsonPath('code', 'STALE_MODERATION_CASE');

        $this->assertSame(ModerationVisibility::Visible, $report->fresh()->moderation_visibility);
    }

    public function test_hiding_a_report_removes_it_from_all_public_endpoints_while_preserving_data_and_notifying_author(): void
    {
        Notification::fake();

        $admin = User::factory()->admin()->create();
        ['author' => $author, 'report' => $report, 'case' => $case] = $this->createQueuedReportCase();
        EvidenceItem::factory()->forReport($report)->create();

        $this->get(route('public-reports.index'))->assertOk()->assertSee($report->reference);
        $this->get(route('public-reports.show', $report->reference))->assertOk();
        $this->getJson('/api/v1/public/reports')->assertOk()->assertJsonFragment(['reference' => $report->reference]);
        $this->getJson('/api/v1/public/reports/'.$report->reference)->assertOk();

        $this->actingAs($admin)
            ->post(route('admin.moderation.cases.decide', $case), [
                'action' => ModerationAction::HideReport->value,
                'reason' => 'Report verified as fabricated spam after manual administrative inspection.',
                'version' => $case->version,
                'confirm_violation' => '1',
                'violation_scope' => 'report_author',
            ])
            ->assertRedirect(route('admin.moderation.cases.show', $case));

        $report->refresh();
        $case->refresh();

        $this->assertSame(ModerationVisibility::Hidden, $report->moderation_visibility);
        $this->assertNotNull($report->moderation_hidden_at);
        $this->assertSame(ModerationStatus::Resolved, $case->status);
        $this->assertSame(ReportStatus::Verified, $report->status);
        $this->assertSame(1, EvidenceItem::where('report_id', $report->id)->count());

        // Public endpoints no longer expose the hidden report.
        $this->get(route('public-reports.index'))->assertOk()->assertDontSee($report->reference);
        $this->get(route('public-reports.index', ['search' => $report->title]))->assertOk()->assertDontSee($report->reference);
        $this->get(route('public-reports.show', $report->reference))->assertNotFound();
        $this->getJson('/api/v1/public/reports')->assertOk()->assertJsonMissing(['reference' => $report->reference]);
        $this->getJson('/api/v1/public/reports/'.$report->reference)->assertNotFound();

        Notification::assertSentTo($author, ModerationOutcomeNotification::class);

        // Audit log integration displays moderation events cleanly.
        $this->actingAs($admin)
            ->get(route('admin.audit.index', ['action' => 'moderation.report_hidden']))
            ->assertOk()
            ->assertSee($report->reference);

        // Restoring returns visibility when approved for publication.
        $this->actingAs($admin)
            ->post(route('admin.moderation.cases.decide', $case), [
                'action' => ModerationAction::RestoreReport->value,
                'reason' => 'Author supplied corroborating evidence resolving moderation concern.',
                'version' => $case->version,
            ])
            ->assertRedirect();

        $this->assertSame(ModerationVisibility::Visible, $report->fresh()->moderation_visibility);
        $this->get(route('public-reports.show', $report->reference))->assertOk();
    }

    public function test_restoring_unapproved_report_still_keeps_it_non_public(): void
    {
        $admin = User::factory()->admin()->create();
        ['report' => $report, 'case' => $case] = $this->createQueuedReportCase(
            status: ModerationStatus::Resolved,
            isPublished: false
        );

        $report->forceFill([
            'moderation_visibility' => ModerationVisibility::Hidden->value,
            'moderation_hidden_at' => now(),
            'moderation_hidden_by' => $admin->id,
        ])->save();

        $this->actingAs($admin)
            ->post(route('admin.moderation.cases.decide', $case), [
                'action' => ModerationAction::RestoreReport->value,
                'reason' => 'Lifting moderation hold while publication workflow remains unpublished.',
                'version' => $case->version,
            ])
            ->assertRedirect();

        $this->assertSame(ModerationVisibility::Visible, $report->fresh()->moderation_visibility);
        $this->get(route('public-reports.show', $report->reference))->assertNotFound();
    }
}
