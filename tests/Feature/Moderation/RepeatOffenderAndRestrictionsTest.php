<?php

namespace Tests\Feature\Moderation;

use App\Enums\ModerationAction;
use App\Enums\ModerationStatus;
use App\Enums\ModerationVisibility;
use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Enums\UserModerationActionType;
use App\Models\ModerationCase;
use App\Models\ModerationDecision;
use App\Models\Report;
use App\Models\User;
use App\Models\UserModerationAction;
use App\Notifications\Moderation\UserModerationActionNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RepeatOffenderAndRestrictionsTest extends TestCase
{
    use RefreshDatabase;

    private function createOffenderWithConfirmedViolations(int $count = 3): array
    {
        $admin = User::factory()->admin()->create();
        $offender = User::factory()->create(['name' => 'Repeat Offender Test User']);

        foreach (range(1, $count) as $i) {
            $report = Report::factory()->submitted()->create([
                'user_id' => $offender->id,
                'moderation_visibility' => ModerationVisibility::Hidden->value,
            ]);

            $case = ModerationCase::factory()->create([
                'report_id' => $report->id,
                'status' => ModerationStatus::Resolved->value,
                'active_lock_report_id' => null,
            ]);

            ModerationDecision::create([
                'moderation_case_id' => $case->id,
                'report_id' => $report->id,
                'administrator_id' => $admin->id,
                'action' => ModerationAction::HideReport->value,
                'previous_visibility' => ModerationVisibility::Visible->value,
                'new_visibility' => ModerationVisibility::Hidden->value,
                'decision_reason' => "Confirmed violation #{$i} during repeat offender testing.",
                'confirms_violation' => true,
                'target_user_id' => $offender->id,
                'violation_scope' => 'report_author',
                'created_at' => now()->subDays($i),
            ]);
        }

        return compact('admin', 'offender');
    }

    public function test_admin_can_view_offender_file_issue_warning_and_restriction_and_admins_cannot_be_restricted(): void
    {
        Notification::fake();

        ['admin' => $admin, 'offender' => $offender] = $this->createOffenderWithConfirmedViolations(3);
        $secondAdmin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.moderation.offenders.index'))
            ->assertOk()
            ->assertSee($offender->name);

        $this->actingAs($admin)
            ->get(route('admin.moderation.offenders.show', $offender))
            ->assertOk()
            ->assertSee('3')
            ->assertSee(__('moderation.recommendations.repeat_offender_review'));

        // Issue formal warning.
        $this->actingAs($admin)
            ->post(route('admin.moderation.offenders.actions.store', $offender), [
                'action' => UserModerationActionType::Warning->value,
                'reason' => 'Formal warning recorded for three confirmed duplicate spam submissions.',
            ])
            ->assertRedirect(route('admin.moderation.offenders.show', $offender));

        $this->assertDatabaseHas('user_moderation_actions', [
            'user_id' => $offender->id,
            'action_type' => UserModerationActionType::Warning->value,
        ]);

        // Issue temporary reporting restriction.
        $this->actingAs($admin)
            ->post(route('admin.moderation.offenders.actions.store', $offender), [
                'action' => UserModerationActionType::TemporaryReportingRestriction->value,
                'duration_days' => 14,
                'reason' => 'Applying a 14-day reporting cooldown after continued abusive submissions.',
            ])
            ->assertRedirect(route('admin.moderation.offenders.show', $offender));

        Notification::assertSentToTimes($offender, UserModerationActionNotification::class, 2);

        $this->assertDatabaseHas('admin_audit_events', [
            'action' => 'moderation.reporting_restricted',
            'subject_type' => 'user',
            'subject_id' => (string) $offender->id,
        ]);

        // Administrator accounts cannot receive citizen moderation restrictions.
        Sanctum::actingAs($admin);
        $this->postJson(route('api.v1.admin.moderation.offenders.actions.store', $secondAdmin), [
            'action' => UserModerationActionType::Warning->value,
            'reason' => 'Should be rejected cleanly because target is an admin.',
        ])->assertUnprocessable()->assertJsonPath('code', 'CANNOT_MODERATE_ADMIN');
    }

    public function test_reporting_restriction_blocks_web_api_and_offline_submissions_while_preserving_drafts_and_revocation_lifts_block(): void
    {
        ['admin' => $admin, 'offender' => $offender] = $this->createOffenderWithConfirmedViolations(1);

        $draft = Report::factory()->create([
            'user_id' => $offender->id,
            'status' => ReportStatus::Draft->value,
        ]);

        $restriction = UserModerationAction::create([
            'user_id' => $offender->id,
            'administrator_id' => $admin->id,
            'action_type' => UserModerationActionType::TemporaryReportingRestriction->value,
            'reason' => 'Temporary submission restriction for automated enforcement testing.',
            'starts_at' => now()->subMinute(),
            'expires_at' => now()->addDays(7),
        ]);

        // Restricted user can still view dashboard, edit drafts, and view own report.
        $this->actingAs($offender)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(__('moderation.citizen.restriction_banner_title'));

        $this->actingAs($offender)
            ->get(route('reports.edit', $draft->uuid))
            ->assertOk();

        // Web submission of existing draft is blocked while draft remains intact.
        $this->actingAs($offender)
            ->post(route('reports.submit', $draft->uuid))
            ->assertRedirect(route('reports.show', $draft->uuid))
            ->assertSessionHas('error');

        $this->assertSame(ReportStatus::Draft, $draft->fresh()->status);

        // API submission is blocked with 403.
        Sanctum::actingAs($offender);
        $this->postJson('/api/v1/reports/'.$draft->uuid.'/submit')
            ->assertForbidden();

        // Offline PWA sync + submission endpoint enforces the same restriction (403 REPORTING_RESTRICTED).
        $clientUuid = '11111111-1111-4111-8111-111111111111';
        $this->actingAs($offender)
            ->postJson(route('reports.offline-api.sync'), [
                'owner' => (string) $offender->id,
                'client_uuid' => $clientUuid,
                'client_version' => 1,
                'expected_server_version' => null,
                'sync_authorized' => true,
                'payload' => [
                    'title' => 'Fictional offline draft blocked under restriction',
                    'category' => ReportCategory::Bribery->value,
                    'description' => 'Fictional narrative explaining an incident offline while restricted.',
                    'incident_date' => now()->subDay()->format('Y-m-d'),
                    'division' => 'Dhaka',
                    'district' => 'Dhaka',
                ],
                'attachments' => [],
            ])
            ->assertCreated();

        $this->actingAs($offender)
            ->postJson(route('reports.offline-api.submit', ['clientUuid' => $clientUuid]), [
                'owner' => (string) $offender->id,
                'client_version' => 1,
                'confirmed' => true,
            ])
            ->assertForbidden()
            ->assertJsonPath('code', 'REPORTING_RESTRICTED');

        // Revoke restriction early -> citizen can submit again immediately.
        $this->actingAs($admin)
            ->post(route('admin.moderation.actions.revoke', $restriction), [
                'reason' => 'Appeal accepted by moderation team; lifting restriction early.',
            ])
            ->assertRedirect(route('admin.moderation.offenders.show', $offender));

        $this->assertNotNull($restriction->fresh()->revoked_at);

        $this->actingAs($offender)
            ->post(route('reports.submit', $draft->uuid))
            ->assertRedirect();

        $this->assertNotSame(ReportStatus::Draft, $draft->fresh()->status);
    }

    public function test_expired_restriction_automatically_stops_blocking(): void
    {
        $admin = User::factory()->admin()->create();
        $citizen = User::factory()->create();
        $draft = Report::factory()->create([
            'user_id' => $citizen->id,
            'status' => ReportStatus::Draft->value,
        ]);

        UserModerationAction::create([
            'user_id' => $citizen->id,
            'administrator_id' => $admin->id,
            'action_type' => UserModerationActionType::TemporaryReportingRestriction->value,
            'reason' => 'Previously expired temporary restriction.',
            'starts_at' => now()->subDays(10),
            'expires_at' => now()->subMinute(),
        ]);

        $this->actingAs($citizen)
            ->post(route('reports.submit', $draft->uuid))
            ->assertRedirect();

        $this->assertNotSame(ReportStatus::Draft, $draft->fresh()->status);
    }
}
