<?php

namespace Tests\Feature\CivicRewards;

use App\Enums\CivicContributionType;
use App\Enums\CivicTransactionType;
use App\Exceptions\CivicRewardsException;
use App\Models\AdminAuditEvent;
use App\Models\CivicPointTransaction;
use App\Models\Report;
use App\Models\ReportFollowUp;
use App\Models\User;
use App\Models\UserBadge;
use App\Services\CivicRewards\CivicPointService;
use App\Services\CivicRewards\EducationalArticleContributionBridge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CivicPointsAndBadgesTest extends TestCase
{
    use RefreshDatabase;

    private function createFollowUp(User $citizen, ?Report $report = null): ReportFollowUp
    {
        $report ??= Report::factory()->submitted()->create();

        return ReportFollowUp::query()->create([
            'uuid' => (string) Str::uuid(),
            'report_id' => $report->getKey(),
            'user_id' => $citizen->getKey(),
            'content' => 'Citizen submitted verifiable case update with municipal timeline.',
            'idempotency_key' => (string) Str::uuid(),
            'submitted_at' => now(),
            'approval_status' => 'pending',
        ]);
    }

    public function test_admin_can_approve_useful_follow_up_and_trigger_badge_and_notification_once(): void
    {
        $admin = User::factory()->admin()->create();
        $citizen = User::factory()->create();
        $followUp = $this->createFollowUp($citizen);

        $this->actingAs($admin)
            ->post(route('admin.reports.follow-ups.approve', $followUp), [
                'reason' => 'Provides verified supporting inspection timeline.',
            ])
            ->assertRedirect();

        $followUp->refresh();
        $this->assertSame('approved', $followUp->approval_status);
        $this->assertSame(10, $citizen->civicPointsTotal());
        $this->assertSame(1, UserBadge::query()->active()->where('user_id', $citizen->getKey())->count());

        $this->assertSame(1, $citizen->notifications()->where('data->type', 'civic_rewards.points_earned')->count());
        $this->assertSame(1, $citizen->notifications()->where('data->type', 'civic_rewards.badge_earned')->count());

        $this->assertDatabaseHas('admin_audit_events', [
            'action' => 'civic_points.follow_up_approved',
            'actor_id' => $admin->getKey(),
            'subject_reference' => $followUp->uuid,
        ]);
    }

    public function test_non_admin_and_self_approval_are_strictly_forbidden(): void
    {
        $admin = User::factory()->admin()->create();
        $citizen = User::factory()->create();
        $otherCitizen = User::factory()->create();
        $followUp = $this->createFollowUp($citizen);

        $this->actingAs($otherCitizen)
            ->post(route('admin.reports.follow-ups.approve', $followUp), [
                'reason' => 'Unauthorized citizen attempt to approve.',
            ])
            ->assertForbidden();

        $ownAdminFollowUp = $this->createFollowUp($admin);
        $this->actingAs($admin)
            ->post(route('admin.reports.follow-ups.approve', $ownAdminFollowUp), [
                'reason' => 'Administrator attempting self approval.',
            ])
            ->assertForbidden();

        $this->assertSame(0, $citizen->civicPointsTotal());
        $this->assertSame(0, $admin->civicPointsTotal());
    }

    public function test_duplicate_award_and_repeated_reversal_and_reapproval_after_invalidation_are_blocked(): void
    {
        $admin = User::factory()->admin()->create();
        $citizen = User::factory()->create();
        $followUp = $this->createFollowUp($citizen);
        $service = app(CivicPointService::class);

        $result = $service->approveAndAwardFollowUp($followUp, $admin, 'Initial valid approval with verified facts.');
        $this->assertSame(10, $result['transaction']->points);

        // Duplicate approval must fail with 409 and never add another +10.
        try {
            $service->approveAndAwardFollowUp($followUp->fresh(), $admin, 'Duplicate award attempt.');
            $this->fail('Duplicate approval should throw CivicRewardsException.');
        } catch (CivicRewardsException $e) {
            $this->assertSame(409, $e->getCode());
        }
        $this->assertSame(10, $citizen->civicPointsTotal());

        // Invalidate & reverse.
        $service->invalidateFollowUp($followUp->fresh(), $admin, 'Follow-up later proved off-topic duplicate.');
        $this->assertSame(0, $citizen->civicPointsTotal());
        $this->assertSame(0, UserBadge::query()->active()->where('user_id', $citizen->getKey())->count());

        // Repeated reversal must fail cleanly.
        try {
            $service->invalidateFollowUp($followUp->fresh(), $admin, 'Second reversal attempt.');
            $this->fail('Repeated invalidation should throw CivicRewardsException.');
        } catch (CivicRewardsException $e) {
            $this->assertSame(409, $e->getCode());
        }

        // Default reapproval policy blocks re-rewarding invalidated contribution.
        try {
            $service->approveAndAwardFollowUp($followUp->fresh(), $admin, 'Attempting to re-reward invalidated contribution.');
            $this->fail('Reapproval after invalidation should be blocked by default.');
        } catch (CivicRewardsException $e) {
            $this->assertSame(409, $e->getCode());
        }

        // Explicit opt-in policy allows re-approval when config enables it without duplicate active lock conflict.
        config()->set('civic_rewards.allow_reapproval_after_invalidation', true);
        $service->approveAndAwardFollowUp($followUp->fresh(), $admin, 'Allowed only when explicit reapproval policy is enabled.');
        $this->assertSame(10, $citizen->civicPointsTotal());
    }

    public function test_educational_article_contract_awards_twenty_five_points_and_can_be_reversed(): void
    {
        $admin = User::factory()->admin()->create();
        $citizen = User::factory()->create();
        $service = app(CivicPointService::class);

        $bridge = new EducationalArticleContributionBridge(
            authorUserId: $citizen->getKey(),
            articleUuid: 'article-ext-001',
            isApprovedAndPublished: true,
            approvedByAdminId: $admin->getKey(),
            reason: 'Educational article on public procurement oversight approved.',
        );

        $award = $service->awardApprovedContribution($bridge, $admin);
        $this->assertSame(25, $award['transaction']->points);
        $this->assertSame(25, $citizen->civicPointsTotal());

        // Second article pushes citizen to 50 points -> unlocks knowledge_contributor AND community_supporter.
        $bridgeTwo = new EducationalArticleContributionBridge(
            authorUserId: $citizen->getKey(),
            articleUuid: 'article-ext-002',
            isApprovedAndPublished: true,
            approvedByAdminId: $admin->getKey(),
            reason: 'Second published civic educational resource.',
        );
        $service->awardApprovedContribution($bridgeTwo, $admin);
        $this->assertSame(50, $citizen->civicPointsTotal());

        $earnedCodes = UserBadge::query()
            ->active()
            ->with('badge')
            ->where('user_id', $citizen->getKey())
            ->get()
            ->pluck('badge.code')
            ->all();

        $this->assertContains('first_contribution', $earnedCodes);
        $this->assertContains('knowledge_contributor', $earnedCodes);
        $this->assertContains('community_supporter', $earnedCodes);

        // Reverse first article via admin route -> drops to 25, revokes knowledge_contributor & community_supporter!
        $this->actingAs($admin)
            ->post(route('admin.civic-contributions.invalidate', $award['approval']->uuid), [
                'reason' => 'Article withdrawn for factual correction.',
            ])
            ->assertRedirect();

        $this->assertSame(25, $citizen->civicPointsTotal());
        $remainingCodes = UserBadge::query()
            ->active()
            ->with('badge')
            ->where('user_id', $citizen->getKey())
            ->get()
            ->pluck('badge.code')
            ->all();

        $this->assertContains('first_contribution', $remainingCodes);
        $this->assertNotContains('knowledge_contributor', $remainingCodes);
        $this->assertNotContains('community_supporter', $remainingCodes);
    }

    public function test_admin_point_adjustment_rejects_negative_balance_and_records_audit_trail(): void
    {
        $admin = User::factory()->admin()->create();
        $citizen = User::factory()->create();

        $this->actingAs($admin)
            ->post(route('admin.civic-contributions.adjust'), [
                'user_id' => $citizen->getKey(),
                'points_delta' => -15,
                'reason' => 'Attempting adjustment below zero balance.',
            ])
            ->assertSessionHasErrors('civic_rewards');

        $this->assertSame(0, $citizen->civicPointsTotal());

        $this->actingAs($admin)
            ->post(route('admin.civic-contributions.adjust'), [
                'user_id' => $citizen->getKey(),
                'points_delta' => 15,
                'reason' => 'Manual civic workshop contribution credit.',
            ])
            ->assertRedirect();

        $this->assertSame(15, $citizen->civicPointsTotal());
        $this->assertSame(
            1,
            CivicPointTransaction::query()
                ->where('user_id', $citizen->getKey())
                ->where('contribution_type', CivicContributionType::AdminAdjustment->value)
                ->where('transaction_type', CivicTransactionType::Adjustment->value)
                ->count()
        );
        $this->assertTrue(AdminAuditEvent::query()->where('action', 'civic_points.adjusted')->exists());
    }
}
