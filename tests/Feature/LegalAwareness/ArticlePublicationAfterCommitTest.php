<?php

namespace Tests\Feature\LegalAwareness;

use App\Jobs\SendArticlePublishedNotifications;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\ContributorApproval;
use App\Models\Topic;
use App\Models\User;
use App\Services\LegalAwareness\ArticlePublishingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class ArticlePublicationAfterCommitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate')->assertExitCode(0);
    }

    public function test_only_a_committed_first_publication_dispatches_the_notification_job(): void
    {
        Queue::fake();
        $author = User::factory()->create();
        ContributorApproval::query()->create(['user_id' => $author->getKey(), 'approved_at' => now()]);
        $topic = Topic::query()->create([
            'slug' => 'after-commit-topic',
            'name_en' => 'After commit topic',
            'name_bn' => 'প্রকাশের পর বিষয়',
        ]);
        $article = app(ArticlePublishingService::class)->create($author, $this->payload($topic, 'draft'));
        Queue::assertNothingPushed();
        $article = $article->fresh();

        DB::beginTransaction();
        app(ArticlePublishingService::class)->transition($author, $article, 'publish', (int) $article->version);
        Queue::assertNothingPushed();
        DB::rollBack();
        Queue::assertNothingPushed();
        $this->assertSame(Article::DRAFT, $article->fresh()->status);
        $article = $article->fresh();

        $article = app(ArticlePublishingService::class)->transition(
            $author,
            $article,
            'publish',
            (int) $article->version
        );
        $this->assertSame(2, (int) $article->version);
        Queue::assertPushed(SendArticlePublishedNotifications::class, 1);

        $article = Article::query()->findOrFail($article->getKey());
        $article = app(ArticlePublishingService::class)->update($author, $article, [
            'article_category_id' => $article->article_category_id,
            'slug' => $article->slug,
            'title_en' => 'Ordinary published edit',
            'body_en' => 'Edited content.',
            'intent' => 'update',
            'version' => (int) $article->version,
        ]);
        $this->assertSame(3, (int) $article->version);
        $article = Article::query()->findOrFail($article->getKey());
        $article = app(ArticlePublishingService::class)->transition($author, $article, 'unpublish', (int) $article->version);
        $this->assertSame(4, (int) $article->version);
        $article = Article::query()->findOrFail($article->getKey());
        $article = app(ArticlePublishingService::class)->transition($author, $article, 'publish', (int) $article->version);
        $this->assertSame(5, (int) $article->version);
        Queue::assertPushed(SendArticlePublishedNotifications::class, 1);

        $publishData = $this->payload($topic, 'publish');
        $createdPublishedArticle = app(ArticlePublishingService::class)->create($author, $publishData);
        app(ArticlePublishingService::class)->create($author, $publishData);
        Queue::assertPushed(SendArticlePublishedNotifications::class, 2);

        $draft = app(ArticlePublishingService::class)->create($author, $this->payload($topic, 'draft'));
        $draft = $draft->fresh();
        $publishData = $this->payload($topic, 'publish');
        $publishData['slug'] = $draft->slug;
        $publishData['submission_key'] = null;
        $publishData['version'] = (int) $draft->version;
        app(ArticlePublishingService::class)->update($author, $draft, $publishData);
        Queue::assertPushed(SendArticlePublishedNotifications::class, 3);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Topic $topic, string $intent): array
    {
        return [
            'article_category_id' => ArticleCategory::query()->where('slug', 'legal-rights')->value('id'),
            'submission_key' => (string) Str::uuid(),
            'slug' => 'after-commit-'.Str::lower(Str::random(8)),
            'title_en' => 'A notification publication test',
            'title_bn' => 'বিজ্ঞপ্তি প্রকাশ পরীক্ষা',
            'body_en' => 'Fictional test body.',
            'body_bn' => 'কাল্পনিক পরীক্ষার বিষয়বস্তু।',
            'topics' => [$topic->getKey()],
            'intent' => $intent,
        ];
    }
}
