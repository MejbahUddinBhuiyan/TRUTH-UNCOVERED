<?php

namespace Tests\Feature\CivicRewards;

use App\Enums\CivicContributionType;
use App\Models\Report;
use App\Models\ReportFollowUp;
use App\Models\User;
use App\Services\CivicRewards\CivicPointService;
use App\Services\CivicRewards\EducationalArticleContributionBridge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ContributionHistoryAndLocalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_civic_rewards_translations_have_identical_nonempty_keys_and_bilingual_rendering(): void
    {
        $en = Arr::dot(require lang_path('en/civic_rewards.php'));
        $bn = Arr::dot(require lang_path('bn/civic_rewards.php'));

        $this->assertSame(array_keys($en), array_keys($bn));
        foreach ([$en, $bn] as $translations) {
            $invalid = array_keys(array_filter($translations, fn ($v) => ! is_string($v) || trim($v) === ''));
            $this->assertSame([], $invalid, 'Every civic_rewards translation string must be non-empty.');
        }

        $citizen = User::factory()->create();

        $this->actingAs($citizen)
            ->withSession(['locale' => 'bn'])
            ->get(route('civic.contributions'))
            ->assertOk()
            ->assertSee('<html lang="bn">', false)
            ->assertSee('আমার নাগরিক অবদান')
            ->assertDontSee('civic_rewards.');

        $this->withSession(['locale' => 'bn'])
            ->get(route('leaderboard.index'))
            ->assertOk()
            ->assertSee('পাবলিক নাগরিক অবদানকারী লিডারবোর্ড')
            ->assertDontSee('civic_rewards.');
    }

    public function test_citizen_can_filter_own_history_and_never_sees_another_citizens_records(): void
    {
        $admin = User::factory()->admin()->create();
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $service = app(CivicPointService::class);
        $report = Report::factory()->submitted()->create();

        $aliceFollowUp = ReportFollowUp::query()->create([
            'uuid' => (string) Str::uuid(),
            'report_id' => $report->getKey(),
            'user_id' => $alice->getKey(),
            'content' => 'Alice useful follow-up.',
            'idempotency_key' => (string) Str::uuid(),
            'submitted_at' => now(),
        ]);
        $service->approveAndAwardFollowUp($aliceFollowUp, $admin, 'Approved Alice follow-up.');

        $bobArticle = new EducationalArticleContributionBridge(
            authorUserId: $bob->getKey(),
            articleUuid: 'bob-secret-article-999',
            isApprovedAndPublished: true,
            approvedByAdminId: $admin->getKey(),
            reason: 'Bob exclusive educational article.',
        );
        $service->awardApprovedContribution($bobArticle, $admin);

        // API ownership isolation via Sanctum
        Sanctum::actingAs($alice);
        $apiResponse = $this->getJson(route('api.v1.my-contributions', [
            'contribution_type' => CivicContributionType::ApprovedFollowUp->value,
        ]))->assertOk();

        $apiResponse->assertJsonPath('data.points_total', 10);
        $apiResponse->assertJsonCount(1, 'data.transactions');
        $this->assertStringNotContainsString('bob-secret-article-999', $apiResponse->getContent());

        // Filter mismatch returns 0 transactions cleanly on web & API.
        $this->getJson(route('api.v1.my-contributions', [
            'contribution_type' => CivicContributionType::ApprovedArticle->value,
        ]))->assertOk()->assertJsonCount(0, 'data.transactions');

        // Unauthenticated requests are rejected safely.
        $this->app->make('auth')->forgetGuards();
        $this->get(route('civic.contributions'))->assertRedirect(route('login'));
        $this->getJson(route('api.v1.my-contributions'))->assertUnauthorized();
    }
}
