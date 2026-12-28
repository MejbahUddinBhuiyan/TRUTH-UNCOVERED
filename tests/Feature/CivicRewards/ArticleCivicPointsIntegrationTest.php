<?php

namespace Tests\Feature\CivicRewards;

use App\Enums\CivicContributionType;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\CivicContributionApproval;
use App\Models\CivicPointTransaction;
use App\Models\ContributorApproval;
use App\Models\User;
use App\Models\UserBadge;
use App\Notifications\CivicRewards\CivicPointsEarnedNotification;
use App\Services\LegalAwareness\ArticlePublishingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class ArticleCivicPointsIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function createCategory(): ArticleCategory
    {
        return ArticleCategory::query()->create([
            'slug' => 'civic-rights-'.Str::random(6),
            'name_en' => 'Citizen Rights',
            'name_bn' => 'নাগরিক অধিকার',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function articlePayload(ArticleCategory $category, string $intent = 'draft', ?int $version = null): array
    {
        $payload = [
            'article_category_id' => $category->getKey(),
            'title_en' => 'Right to Information Guide '.Str::random(6),
            'title_bn' => 'তথ্য অধিকার নির্দেশিকা',
            'excerpt_en' => 'Short guide on filing RTI applications cleanly.',
            'body_en' => 'Detailed legal awareness article body covering procedures under the Right to Information Act.',
            'submission_key' => (string) Str::uuid(),
            'intent' => $intent,
        ];

        if ($version !== null) {
            $payload['version'] = $version;
        }

        return $payload;
    }

    public function test_approved_contributor_earns_twenty_five_points_once_on_publish_and_unlocks_badges(): void
    {
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $contributor = User::factory()->create();
        ContributorApproval::query()->create([
            'user_id' => $contributor->getKey(),
            'approved_by' => $admin->getKey(),
            'approved_at' => now(),
            'approval_reason' => 'Verified civic legal educator.',
        ]);

        $category = $this->createCategory();
        $service = app(ArticlePublishingService::class);

        // Creating a draft grants 0 points.
        $draft = $service->create($contributor, $this->articlePayload($category, 'draft'))->fresh();
        $this->assertSame(0, $contributor->civicPointsTotal());

        // Publishing transitions it cleanly -> +25 points + first_contribution badge + notification + audit log.
        $published = $service->transition($contributor, $draft, 'publish', (int) $draft->version)->fresh();
        $this->assertSame(Article::PUBLISHED, $published->status);
        $this->assertSame(25, $contributor->civicPointsTotal());

        $earnedCodes = UserBadge::query()
            ->active()
            ->with('badge')
            ->where('user_id', $contributor->getKey())
            ->get()
            ->pluck('badge.code')
            ->all();
        $this->assertContains('first_contribution', $earnedCodes);

        // Editing an already-published article must NOT double-award points.
        $service->update($contributor, $published->fresh(), [
            ...$this->articlePayload($category, 'update', (int) $published->version),
            'slug' => $published->slug,
        ]);
        $this->assertSame(25, $contributor->civicPointsTotal());

        // Publishing a second article pushes balance to 50 and unlocks knowledge_contributor + community_supporter.
        $second = $service->create($contributor, $this->articlePayload($category, 'publish'))->fresh();
        $this->assertSame(Article::PUBLISHED, $second->status);
        $this->assertSame(50, $contributor->civicPointsTotal());

        $codesAfterTwo = UserBadge::query()
            ->active()
            ->with('badge')
            ->where('user_id', $contributor->getKey())
            ->get()
            ->pluck('badge.code')
            ->all();
        $this->assertContains('knowledge_contributor', $codesAfterTwo);
        $this->assertContains('community_supporter', $codesAfterTwo);

        // Unpublishing second article reverses -25 points and revokes threshold badges cleanly.
        $service->transition($admin, $second->fresh(), 'unpublish', (int) $second->version);
        $this->assertSame(25, $contributor->civicPointsTotal());

        $remainingCodes = UserBadge::query()
            ->active()
            ->with('badge')
            ->where('user_id', $contributor->getKey())
            ->get()
            ->pluck('badge.code')
            ->all();
        $this->assertContains('first_contribution', $remainingCodes);
        $this->assertNotContains('knowledge_contributor', $remainingCodes);
        $this->assertNotContains('community_supporter', $remainingCodes);
    }

    public function test_admin_authored_articles_and_rolled_back_publications_do_not_grant_points(): void
    {
        Queue::fake();
        Notification::fake();

        $admin = User::factory()->admin()->create();
        $contributor = User::factory()->create();
        ContributorApproval::query()->create([
            'user_id' => $contributor->getKey(),
            'approved_by' => $admin->getKey(),
            'approved_at' => now(),
        ]);

        $category = $this->createCategory();
        $service = app(ArticlePublishingService::class);

        // Admin authors do not earn citizen civic points.
        $service->create($admin, $this->articlePayload($category, 'publish'));
        $this->assertSame(0, $admin->civicPointsTotal());

        // Rolled back publication must roll back points and skip notifications.
        $draft = $service->create($contributor, $this->articlePayload($category, 'draft'))->fresh();
        DB::beginTransaction();
        try {
            $service->transition($contributor, $draft, 'publish', (int) $draft->version);
        } finally {
            DB::rollBack();
        }

        $this->assertSame(0, $contributor->civicPointsTotal());
        $this->assertSame(0, CivicPointTransaction::query()->where('user_id', $contributor->getKey())->count());
        Notification::assertNotSentTo($contributor, CivicPointsEarnedNotification::class);
    }

    public function test_admin_can_manually_award_legacy_published_article_from_civic_console(): void
    {
        $admin = User::factory()->admin()->create();
        $contributor = User::factory()->create();
        $category = $this->createCategory();

        // Simulate pre-existing published article created without auto-award.
        $article = Article::query()->create([
            'article_category_id' => $category->getKey(),
            'author_id' => $contributor->getKey(),
            'slug' => 'legacy-article-'.Str::random(6),
            'status' => Article::PUBLISHED,
            'title_en' => 'Legacy Published Civic Guide',
            'body_en' => 'Published legal awareness guide content.',
            'published_at' => now()->subDay(),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.civic-contributions.articles.approve', $article), [
                'reason' => 'Manual civic recognition for published legal guide.',
            ])
            ->assertRedirect();

        $this->assertSame(25, $contributor->civicPointsTotal());
        $this->assertDatabaseHas('civic_contribution_approvals', [
            'user_id' => $contributor->getKey(),
            'contribution_type' => CivicContributionType::ApprovedArticle->value,
            'contribution_reference' => $article->civicContributionReference(),
            'approval_status' => 'approved',
        ]);

        // Admin civic console renders the published article cleanly.
        $this->actingAs($admin)
            ->get(route('admin.civic-contributions.index'))
            ->assertOk()
            ->assertSee('Legacy Published Civic Guide');

        // Reversing via existing invalidate endpoint drops points cleanly back to 0.
        $approval = CivicContributionApproval::query()
            ->where('contribution_reference', $article->civicContributionReference())
            ->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.civic-contributions.invalidate', $approval->uuid), [
                'reason' => 'Article withdrawn due to policy update.',
            ])
            ->assertRedirect();

        $this->assertSame(0, $contributor->civicPointsTotal());
    }
}
