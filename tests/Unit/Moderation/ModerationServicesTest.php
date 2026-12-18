<?php

namespace Tests\Unit\Moderation;

use App\Enums\FlagReason;
use App\Enums\ModerationAction;
use App\Enums\ModerationPriority;
use App\Enums\ModerationStatus;
use App\Enums\ModerationVisibility;
use App\Enums\ReportStatus;
use App\Models\EvidenceItem;
use App\Models\ModerationCase;
use App\Models\ModerationDecision;
use App\Models\PublicCaseSummary;
use App\Models\Report;
use App\Models\ReportFlag;
use App\Models\User;
use App\Services\Moderation\ModerationDecisionService;
use App\Services\Moderation\ModerationQueueService;
use App\Services\Moderation\RepeatOffenderService;
use App\Services\Moderation\ReportVisibilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Tests\TestCase;

class ModerationServicesTest extends TestCase
{
    use RefreshDatabase;

    public function test_english_and_bangla_moderation_and_admin_translation_keys_match_exactly(): void
    {
        $enMod = array_keys(Arr::dot(require base_path('lang/en/moderation.php')));
        $bnMod = array_keys(Arr::dot(require base_path('lang/bn/moderation.php')));
        sort($enMod);
        sort($bnMod);
        $this->assertSame($enMod, $bnMod);

        $enAdmin = array_keys(Arr::dot(require base_path('lang/en/admin.php')));
        $bnAdmin = array_keys(Arr::dot(require base_path('lang/bn/admin.php')));
        sort($enAdmin);
        sort($bnAdmin);
        $this->assertSame($enAdmin, $bnAdmin);
    }

    public function test_queue_service_enforces_threshold_priority_and_never_auto_hides(): void
    {
        $author = User::factory()->create();
        $flaggers = User::factory()->count(5)->create();

        $report = Report::factory()->submitted()->create([
            'user_id' => $author->id,
            'status' => ReportStatus::Verified->value,
        ]);

        PublicCaseSummary::create([
            'reference' => $report->reference,
            'title' => $report->title,
            'summary' => 'Fictional public summary for unit testing queue thresholds.',
            'category' => $report->category->value,
            'division' => $report->division,
            'district' => $report->district,
            'incident_date' => $report->incident_date,
            'approval_status' => 'approved',
            'visibility' => 'published',
            'published_at' => now(),
        ]);

        $queueService = app(ModerationQueueService::class);

        foreach ([0, 1] as $i) {
            ReportFlag::factory()->create([
                'report_id' => $report->id,
                'flagged_by_user_id' => $flaggers[$i]->id,
                'reason' => FlagReason::SpamOrIrrelevant->value,
                'active_lock_token' => ReportFlag::lockTokenFor($report->id, $flaggers[$i]->id),
            ]);

            $this->assertNull($queueService->syncForReport($report, $flaggers[$i]));
        }

        // Third distinct eligible flag creates a single unresolved moderation case.
        ReportFlag::factory()->create([
            'report_id' => $report->id,
            'flagged_by_user_id' => $flaggers[2]->id,
            'reason' => FlagReason::SpamOrIrrelevant->value,
            'active_lock_token' => ReportFlag::lockTokenFor($report->id, $flaggers[2]->id),
        ]);

        $case = $queueService->syncForReport($report, $flaggers[2]);
        $this->assertInstanceOf(ModerationCase::class, $case);
        $this->assertSame(ModerationStatus::PendingReview, $case->status);
        $this->assertSame(ModerationPriority::Normal, $case->priority);
        $this->assertSame(3, $case->eligible_flag_count);
        $this->assertSame(ModerationVisibility::Visible, $report->fresh()->moderation_visibility);

        // Flags 4 and 5 update the same case and escalate priority to high, without auto-hiding.
        foreach ([3, 4] as $i) {
            ReportFlag::factory()->create([
                'report_id' => $report->id,
                'flagged_by_user_id' => $flaggers[$i]->id,
                'reason' => FlagReason::MisleadingInformation->value,
                'active_lock_token' => ReportFlag::lockTokenFor($report->id, $flaggers[$i]->id),
            ]);
            $updated = $queueService->syncForReport($report, $flaggers[$i]);
            $this->assertSame($case->id, $updated->id);
        }

        $case->refresh();
        $this->assertSame(1, ModerationCase::where('report_id', $report->id)->count());
        $this->assertSame(5, $case->eligible_flag_count);
        $this->assertSame(ModerationPriority::High, $case->priority);
        $this->assertSame(ModerationVisibility::Visible, $report->fresh()->moderation_visibility);
    }

    public function test_visibility_service_hide_and_restore_preserve_report_and_evidence(): void
    {
        $admin = User::factory()->admin()->create();
        $report = Report::factory()->submitted()->create(['status' => ReportStatus::Verified->value]);
        EvidenceItem::factory()->forReport($report)->create();

        $service = app(ReportVisibilityService::class);
        $hideResult = $service->hide($report, $admin);

        $this->assertSame(ModerationVisibility::Visible, $hideResult['previous']);
        $this->assertSame(ModerationVisibility::Hidden, $hideResult['current']);
        $this->assertSame(1, EvidenceItem::where('report_id', $report->id)->count());
        $this->assertSame(ReportStatus::Verified, $report->fresh()->status);

        $restoreResult = $service->restore($report->fresh());
        $this->assertSame(ModerationVisibility::Hidden, $restoreResult['previous']);
        $this->assertSame(ModerationVisibility::Visible, $restoreResult['current']);
    }

    public function test_repeat_offender_confirmed_violation_count_excludes_overturned_and_expired_windows(): void
    {
        $admin = User::factory()->admin()->create();
        $offender = User::factory()->create();
        $report1 = Report::factory()->submitted()->create(['user_id' => $offender->id]);
        $report2 = Report::factory()->submitted()->create(['user_id' => $offender->id]);
        $report3 = Report::factory()->submitted()->create(['user_id' => $offender->id]);

        $case1 = ModerationCase::factory()->create(['report_id' => $report1->id, 'active_lock_report_id' => null, 'status' => ModerationStatus::Resolved]);
        $case2 = ModerationCase::factory()->create(['report_id' => $report2->id, 'active_lock_report_id' => null, 'status' => ModerationStatus::Resolved]);
        $case3 = ModerationCase::factory()->create(['report_id' => $report3->id, 'active_lock_report_id' => null, 'status' => ModerationStatus::Resolved]);

        // Valid within window
        ModerationDecision::create([
            'moderation_case_id' => $case1->id,
            'report_id' => $report1->id,
            'administrator_id' => $admin->id,
            'action' => ModerationAction::HideReport->value,
            'previous_visibility' => ModerationVisibility::Visible->value,
            'new_visibility' => ModerationVisibility::Hidden->value,
            'decision_reason' => 'Confirmed fraudulent duplicate report during testing.',
            'confirms_violation' => true,
            'target_user_id' => $offender->id,
            'violation_scope' => 'report_author',
            'created_at' => now()->subDays(5),
        ]);

        // Overturned decision should NOT count
        ModerationDecision::create([
            'moderation_case_id' => $case2->id,
            'report_id' => $report2->id,
            'administrator_id' => $admin->id,
            'action' => ModerationAction::HideReport->value,
            'previous_visibility' => ModerationVisibility::Visible->value,
            'new_visibility' => ModerationVisibility::Hidden->value,
            'decision_reason' => 'Later overturned violation decision.',
            'confirms_violation' => true,
            'target_user_id' => $offender->id,
            'violation_scope' => 'report_author',
            'overturned_at' => now()->subDay(),
            'created_at' => now()->subDays(4),
        ]);

        // Outside 90-day window should NOT count
        ModerationDecision::create([
            'moderation_case_id' => $case3->id,
            'report_id' => $report3->id,
            'administrator_id' => $admin->id,
            'action' => ModerationAction::HideReport->value,
            'previous_visibility' => ModerationVisibility::Visible->value,
            'new_visibility' => ModerationVisibility::Hidden->value,
            'decision_reason' => 'Historical violation outside the configured 90-day window.',
            'confirms_violation' => true,
            'target_user_id' => $offender->id,
            'violation_scope' => 'report_author',
            'created_at' => now()->subDays(120),
        ]);

        $service = app(RepeatOffenderService::class);
        $this->assertSame(1, $service->confirmedViolationCount($offender));
        $this->assertSame('warning_recommended', $service->recommendationLevel(1));
        $this->assertSame('elevated_review', $service->recommendationLevel(2));
        $this->assertSame('repeat_offender_review', $service->recommendationLevel(3));
        $this->assertInstanceOf(ModerationDecisionService::class, app(ModerationDecisionService::class));
    }
}
