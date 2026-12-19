<?php

namespace Tests\Feature\CivicRewards;

use App\Models\Report;
use App\Models\ReportFollowUp;
use App\Models\User;
use App\Models\UserBadge;
use App\Services\CivicRewards\CivicPointService;
use App\Services\CivicRewards\EducationalArticleContributionBridge;
use App\Services\CivicRewards\LeaderboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LeaderboardPrivacyAndRankingTest extends TestCase
{
    use RefreshDatabase;

    private function grantPoints(User $citizen, User $admin, int $articleCount, int $adjustment = 0): void
    {
        $service = app(CivicPointService::class);
        for ($i = 1; $i <= $articleCount; $i++) {
            $service->awardApprovedContribution(
                new EducationalArticleContributionBridge(
                    authorUserId: $citizen->getKey(),
                    articleUuid: Str::uuid()->toString(),
                    isApprovedAndPublished: true,
                    approvedByAdminId: $admin->getKey(),
                    reason: 'Approved civic educational submission.',
                ),
                $admin
            );
        }

        if ($adjustment !== 0) {
            $service->adminAdjustment($citizen, $adjustment, $admin, 'Exact score calibration for ranking test.');
        }
    }

    public function test_users_are_private_by_default_and_opting_out_preserves_points_and_badges(): void
    {
        $admin = User::factory()->admin()->create();
        $citizen = User::factory()->create([
            'name' => 'Secret Citizen Real Name',
            'email' => 'secret-citizen@example.test',
        ]);

        $this->grantPoints($citizen, $admin, 1);
        $this->assertSame(25, $citizen->civicPointsTotal());
        $this->assertSame(1, UserBadge::query()->active()->where('user_id', $citizen->getKey())->count());

        // Not opted in -> excluded from web and API leaderboard.
        $this->get(route('leaderboard.index'))
            ->assertOk()
            ->assertDontSee('Secret Citizen Real Name')
            ->assertDontSee('secret-citizen@example.test');

        $this->getJson(route('api.v1.public.leaderboard'))
            ->assertOk()
            ->assertExactJson([
                'data' => [],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 15, 'total' => 0],
            ]);

        // Email address must be rejected as public display name.
        $this->actingAs($citizen)
            ->post(route('civic.contributions.leaderboard-privacy'), [
                'is_public' => '1',
                'public_display_name' => 'secret-citizen@example.test',
            ])
            ->assertSessionHasErrors('public_display_name');

        // Opt in with safe civic nickname.
        $this->actingAs($citizen)
            ->post(route('civic.contributions.leaderboard-privacy'), [
                'is_public' => '1',
                'public_display_name' => 'Dhaka Watchdog',
            ])
            ->assertRedirect();

        $this->get(route('leaderboard.index'))
            ->assertOk()
            ->assertSee('Dhaka Watchdog')
            ->assertDontSee('Secret Citizen Real Name')
            ->assertDontSee('secret-citizen@example.test');

        // Opt out removes immediately from public leaderboard + cache, while keeping points & badges intact.
        $this->actingAs($citizen)
            ->patchJson(route('api.v1.my-contributions.preferences'), [
                'is_public' => false,
                'public_display_name' => 'Dhaka Watchdog',
            ])
            ->assertOk();

        $this->getJson(route('api.v1.public.leaderboard'))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->assertSame(25, $citizen->civicPointsTotal());
        $this->assertSame(1, UserBadge::query()->active()->where('user_id', $citizen->getKey())->count());
    }

    public function test_deterministic_shared_competition_ranking_across_pages_and_no_pii_leak(): void
    {
        config()->set('civic_rewards.leaderboard.per_page', 2);

        $admin = User::factory()->admin()->create();
        $report = Report::factory()->submitted()->create();
        $leaderboard = app(LeaderboardService::class);

        $c1 = User::factory()->create(['email' => 'alpha@example.test']);
        $c2 = User::factory()->create(['email' => 'beta@example.test']);
        $c3 = User::factory()->create(['email' => 'gamma@example.test']);
        $c4 = User::factory()->create(['email' => 'delta@example.test']);
        $privateLeader = User::factory()->create(['email' => 'private@example.test']);

        $this->grantPoints($c1, $admin, 2); // 50 pts -> rank 1
        $this->grantPoints($c2, $admin, 1, 5); // 30 pts -> rank 2
        $this->grantPoints($c3, $admin, 1, 5); // 30 pts -> rank 2
        $this->grantPoints($c4, $admin, 0, 10); // 10 pts -> rank 4
        $this->grantPoints($privateLeader, $admin, 4); // 100 pts, opted out -> hidden!

        // Add follow-up reference that must never appear on public leaderboard.
        ReportFollowUp::query()->create([
            'uuid' => (string) Str::uuid(),
            'report_id' => $report->getKey(),
            'user_id' => $c1->getKey(),
            'content' => 'Private incident follow-up narrative',
            'idempotency_key' => (string) Str::uuid(),
            'submitted_at' => now(),
        ]);

        $leaderboard->updatePreference($c1, true, 'Alpha Helper');
        $leaderboard->updatePreference($c2, true, 'Beta Helper');
        $leaderboard->updatePreference($c3, true, 'Gamma Helper');
        $leaderboard->updatePreference($c4, true, 'Delta Helper');

        $page1 = $this->getJson(route('api.v1.public.leaderboard', ['page' => 1]))
            ->assertOk()
            ->json('data');

        $this->assertCount(2, $page1);
        $this->assertSame(1, $page1[0]['rank']);
        $this->assertSame('Alpha Helper', $page1[0]['display_name']);
        $this->assertSame(2, $page1[1]['rank']);

        $page2Response = $this->getJson(route('api.v1.public.leaderboard', ['page' => 2]))
            ->assertOk();

        $page2 = $page2Response->json('data');
        $this->assertCount(2, $page2);
        $this->assertSame(2, $page2[0]['rank']);
        $this->assertSame(4, $page2[1]['rank']);
        $this->assertSame('Delta Helper', $page2[1]['display_name']);

        $raw = $page2Response->getContent();
        $this->assertStringNotContainsString('delta@example.test', $raw);
        $this->assertStringNotContainsString('private@example.test', $raw);
        $this->assertStringNotContainsString($report->reference, $raw);
    }

    public function test_leaderboard_handles_fewer_than_three_participants_gracefully(): void
    {
        $admin = User::factory()->admin()->create();
        $citizen = User::factory()->create();
        $this->grantPoints($citizen, $admin, 1);

        app(LeaderboardService::class)->updatePreference($citizen, true, 'Solo Contributor');

        $this->get(route('leaderboard.index'))
            ->assertOk()
            ->assertSee('Solo Contributor')
            ->assertSee('#1');
    }
}
