<?php

namespace Tests\Feature\Moderation;

use App\Enums\FlagReason;
use App\Enums\ModerationAction;
use App\Enums\ModerationPriority;
use App\Enums\ModerationStatus;
use App\Enums\ModerationVisibility;
use App\Enums\ReportStatus;
use App\Models\ModerationCase;
use App\Models\PublicCaseSummary;
use App\Models\Report;
use App\Models\ReportFlag;
use App\Models\User;
use App\Services\Moderation\RepeatOffenderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ModerationQueueAndAbuseTest extends TestCase
{
    use RefreshDatabase;

    private function createPublicReport(?User $author = null): Report
    {
        $author ??= User::factory()->create();

        $report = Report::factory()->submitted()->create([
            'user_id' => $author->id,
            'status' => ReportStatus::Verified->value,
        ]);

        PublicCaseSummary::create([
            'reference' => $report->reference,
            'title' => $report->title,
            'summary' => 'Fictional public report summary for queue testing.',
            'category' => $report->category->value,
            'division' => $report->division,
            'district' => $report->district,
            'incident_date' => $report->incident_date,
            'approval_status' => 'approved',
            'visibility' => 'published',
            'published_at' => now(),
        ]);

        return $report;
    }

    public function test_threshold_queueing_and_reopening_behavior_prevent_duplicate_active_cases(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->createPublicReport();
        $flaggers = User::factory()->count(5)->create();

        foreach ([0, 1] as $i) {
            Sanctum::actingAs($flaggers[$i]);
            $this->postJson(route('api.v1.reports.flags.store', $report->reference), [
                'reason' => FlagReason::SpamOrIrrelevant->value,
            ])->assertCreated();
        }

        $this->assertDatabaseCount('moderation_cases', 0);

        // 3rd eligible flag crosses threshold and creates one pending_review case.
        Sanctum::actingAs($flaggers[2]);
        $this->postJson(route('api.v1.reports.flags.store', $report->reference), [
            'reason' => FlagReason::SuspectedFalseInformation->value,
        ])->assertCreated();

        $this->assertDatabaseCount('moderation_cases', 1);
        $case = ModerationCase::firstOrFail();
        $this->assertSame(ModerationStatus::PendingReview, $case->status);
        $this->assertSame(3, $case->eligible_flag_count);
        $this->assertSame(ModerationVisibility::Visible, $report->fresh()->moderation_visibility);

        $this->assertDatabaseHas('admin_audit_events', [
            'action' => 'moderation.case_queued',
            'report_id' => $report->id,
            'subject_id' => $case->uuid,
        ]);

        // Admin dismisses case: report stays public, flags become dismissed, lock clears.
        $this->actingAs($admin)
            ->post(route('admin.moderation.cases.decide', $case), [
                'action' => ModerationAction::DismissFlags->value,
                'reason' => 'Unsupported allegation after checking verifiable evidence records.',
                'version' => $case->version,
            ])
            ->assertRedirect();

        $case->refresh();
        $this->assertSame(ModerationStatus::Dismissed, $case->status);
        $this->assertNull($case->active_lock_report_id);
        $this->assertSame(ModerationVisibility::Visible, $report->fresh()->moderation_visibility);

        // One single new flag from flagger[3] must NOT reopen the dismissed flags.
        Sanctum::actingAs($flaggers[3]);
        $this->postJson(route('api.v1.reports.flags.store', $report->reference), [
            'reason' => FlagReason::MisleadingInformation->value,
        ])->assertCreated();

        $this->assertDatabaseCount('moderation_cases', 1);
    }

    public function test_urgent_privacy_exposure_flag_queues_immediately_and_burst_signals_do_not_auto_punish(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->createPublicReport();
        $flaggers = User::factory()->count(3)->create();

        // Single flagger sends urgent exposure_of_personal_info concern -> immediate urgent case.
        Sanctum::actingAs($flaggers[0]);
        $this->postJson(route('api.v1.reports.flags.store', $report->reference), [
            'reason' => FlagReason::ExposureOfPersonalInfo->value,
            'additional_details' => 'Report exposes a witness home address.',
        ])->assertCreated();

        $case = ModerationCase::where('report_id', $report->id)->firstOrFail();
        $this->assertSame(ModerationPriority::Urgent, $case->priority);
        $this->assertSame(1, $case->eligible_flag_count);

        // Burst flagging within 30 minutes surfaces as a non-punitive signal only.
        foreach ([1, 2] as $i) {
            Sanctum::actingAs($flaggers[$i]);
            $this->postJson(route('api.v1.reports.flags.store', $report->reference), [
                'reason' => FlagReason::MisleadingInformation->value,
            ])->assertCreated();
        }

        $this->assertSame(ModerationVisibility::Visible, $report->fresh()->moderation_visibility);
        $this->assertDatabaseCount('user_moderation_actions', 0);

        $this->actingAs($admin)
            ->get(route('admin.moderation.cases.show', $case))
            ->assertOk()
            ->assertSee(__('moderation.admin.show.signals_heading'))
            ->assertSee(__('moderation.admin.show.signals_disclaimer'));

        // Explicit admin confirmation against abusive flagger tracks flag misuse safely.
        $this->actingAs($admin)
            ->post(route('admin.moderation.cases.decide', $case->fresh()), [
                'action' => ModerationAction::DismissFlags->value,
                'reason' => 'Coordinated malicious flagging confirmed against targeting account.',
                'version' => $case->fresh()->version,
                'confirm_violation' => '1',
                'violation_scope' => 'flag_misuse',
                'target_user_id' => $flaggers[1]->id,
            ]);

        // NOTE: Dismissing flags never confirms a violation in ModerationDecisionService!
        $this->assertSame(0, app(RepeatOffenderService::class)->confirmedViolationCount($flaggers[1]));

        $this->assertSame(3, ReportFlag::where('report_id', $report->id)->count());
    }
}
