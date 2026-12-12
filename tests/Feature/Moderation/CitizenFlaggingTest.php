<?php

namespace Tests\Feature\Moderation;

use App\Enums\FlagReason;
use App\Enums\ModerationVisibility;
use App\Enums\ReportStatus;
use App\Enums\UserModerationActionType;
use App\Models\PublicCaseSummary;
use App\Models\Report;
use App\Models\ReportFlag;
use App\Models\User;
use App\Models\UserModerationAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CitizenFlaggingTest extends TestCase
{
    use RefreshDatabase;

    private function createPublicReport(?User $author = null, array $reportOverrides = []): Report
    {
        $author ??= User::factory()->create();

        $report = Report::factory()->submitted()->create(array_merge([
            'user_id' => $author->id,
            'status' => ReportStatus::Verified->value,
            'moderation_visibility' => ModerationVisibility::Visible->value,
        ], $reportOverrides));

        PublicCaseSummary::create([
            'reference' => $report->reference,
            'title' => $report->title,
            'summary' => 'Fictional verified public summary used for moderation feature testing.',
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

    public function test_public_report_detail_renders_bilingual_flag_controls_for_signed_in_citizens_and_login_cta_for_guests(): void
    {
        $report = $this->createPublicReport();
        $citizen = User::factory()->create();

        $this->get(route('public-reports.show', $report->reference))
            ->assertOk()
            ->assertSee(__('moderation.citizen.login_cta'));

        $this->actingAs($citizen)
            ->get(route('public-reports.show', $report->reference))
            ->assertOk()
            ->assertSee(__('moderation.citizen.flag_button'));

        $this->actingAs($citizen)
            ->withSession(['locale' => 'bn'])
            ->get(route('public-reports.show', $report->reference))
            ->assertOk()
            ->assertSee('রিপোর্টটি ফ্ল্যাগ করুন');
    }

    public function test_guests_cannot_flag_via_web_or_api(): void
    {
        $report = $this->createPublicReport();

        $this->post(route('reports.flags.store', $report->reference), [
            'reason' => FlagReason::SpamOrIrrelevant->value,
        ])->assertRedirect(route('login'));

        $this->postJson(route('api.v1.reports.flags.store', $report->reference), [
            'reason' => FlagReason::SpamOrIrrelevant->value,
        ])->assertUnauthorized();
    }

    public function test_citizen_can_flag_eligible_public_report_and_flagger_identity_stays_private(): void
    {
        $report = $this->createPublicReport();
        $citizen = User::factory()->create(['name' => 'Secret Flagger Name']);

        $this->actingAs($citizen)
            ->post(route('reports.flags.store', $report->reference), [
                'reason' => FlagReason::MisleadingInformation->value,
                'additional_details' => 'Fictional explanation indicating manipulated dates.',
            ])
            ->assertRedirect()
            ->assertSessionHas('flag_status', __('moderation.messages.flag_submitted'));

        $this->assertDatabaseHas('report_flags', [
            'report_id' => $report->id,
            'flagged_by_user_id' => $citizen->id,
            'reason' => FlagReason::MisleadingInformation->value,
            'review_status' => 'pending',
        ]);

        $this->actingAs($citizen)
            ->get(route('public-reports.show', $report->reference))
            ->assertOk()
            ->assertSee(__('moderation.citizen.already_flagged'))
            ->assertDontSee('Secret Flagger Name');
    }

    public function test_citizen_cannot_self_flag_or_submit_duplicate_active_flag(): void
    {
        $author = User::factory()->create();
        $citizen = User::factory()->create();
        $report = $this->createPublicReport($author);

        Sanctum::actingAs($author);
        $this->postJson(route('api.v1.reports.flags.store', $report->reference), [
            'reason' => FlagReason::Other->value,
        ])->assertForbidden()->assertJsonPath('code', 'SELF_FLAG_FORBIDDEN');

        Sanctum::actingAs($citizen);
        $this->postJson(route('api.v1.reports.flags.store', $report->reference), [
            'reason' => FlagReason::SuspectedFalseInformation->value,
            'additional_details' => 'First concern.',
        ])->assertCreated();

        $this->postJson(route('api.v1.reports.flags.store', $report->reference), [
            'reason' => FlagReason::SpamOrIrrelevant->value,
        ])->assertConflict()->assertJsonPath('code', 'DUPLICATE_FLAG');

        $this->assertSame(1, ReportFlag::where('report_id', $report->id)->count());
    }

    public function test_cannot_flag_draft_private_or_hidden_reports_and_validation_rejects_bad_inputs(): void
    {
        $citizen = User::factory()->create();
        $draft = Report::factory()->create(['status' => ReportStatus::Draft->value]);
        $unpublished = Report::factory()->submitted()->create(['status' => ReportStatus::UnderReview->value]);
        $hidden = $this->createPublicReport(null, ['moderation_visibility' => ModerationVisibility::Hidden->value]);

        Sanctum::actingAs($citizen);

        $this->postJson(route('api.v1.reports.flags.store', $draft->uuid), [
            'reason' => FlagReason::SpamOrIrrelevant->value,
        ])->assertNotFound();

        $this->postJson(route('api.v1.reports.flags.store', $unpublished->reference), [
            'reason' => FlagReason::SpamOrIrrelevant->value,
        ])->assertNotFound();

        $this->postJson(route('api.v1.reports.flags.store', $hidden->reference), [
            'reason' => FlagReason::SpamOrIrrelevant->value,
        ])->assertNotFound();

        $public = $this->createPublicReport();
        $this->postJson(route('api.v1.reports.flags.store', $public->reference), [
            'reason' => 'not-a-valid-reason',
            'additional_details' => str_repeat('a', 1001),
        ])->assertUnprocessable()->assertJsonValidationErrors(['reason', 'additional_details']);
    }

    public function test_flagging_rate_limit_and_active_flagging_restriction_are_enforced(): void
    {
        config(['moderation.flag_rate_limit_per_hour' => 2]);
        $citizen = User::factory()->create();
        Sanctum::actingAs($citizen);

        $r1 = $this->createPublicReport();
        $r2 = $this->createPublicReport();
        $r3 = $this->createPublicReport();

        $this->postJson(route('api.v1.reports.flags.store', $r1->reference), [
            'reason' => FlagReason::SpamOrIrrelevant->value,
        ])->assertCreated();

        $this->postJson(route('api.v1.reports.flags.store', $r2->reference), [
            'reason' => FlagReason::SpamOrIrrelevant->value,
        ])->assertCreated();

        $this->postJson(route('api.v1.reports.flags.store', $r3->reference), [
            'reason' => FlagReason::SpamOrIrrelevant->value,
        ])->assertTooManyRequests();

        // Active temporary flagging restriction blocks flagging even a fresh citizen.
        $restrictedUser = User::factory()->create();
        $admin = User::factory()->admin()->create();
        UserModerationAction::create([
            'user_id' => $restrictedUser->id,
            'administrator_id' => $admin->id,
            'action_type' => UserModerationActionType::TemporaryFlaggingRestriction->value,
            'reason' => 'Confirmed coordinated abusive flagging test.',
            'starts_at' => now()->subMinute(),
            'expires_at' => now()->addDays(5),
        ]);

        Sanctum::actingAs($restrictedUser);
        $this->postJson(route('api.v1.reports.flags.store', $r3->reference), [
            'reason' => FlagReason::SpamOrIrrelevant->value,
        ])->assertForbidden()->assertJsonPath('code', 'FLAGGING_RESTRICTED');
    }
}
