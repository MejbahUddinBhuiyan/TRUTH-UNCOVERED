<?php

namespace Tests\Feature\LegalAwareness;

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\ContributorApproval;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ArticleAuthoringAndPublicPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_contributors_can_save_preview_and_repeat_a_create_submission_without_duplicates(): void
    {
        $author = $this->approvedContributor();
        $payload = $this->payload([
            'submission_key' => (string) Str::uuid(),
            'intent' => 'preview',
            'body_en' => "<script>alert('not executable')</script>\nPlain article text.",
        ]);

        $this->actingAs($author)
            ->get(route('legal.contributor.articles.create'))
            ->assertOk()
            ->assertSee('Save Draft');
        $this->post(route('legal.contributor.articles.store'), $payload)->assertRedirect();
        $this->post(route('legal.contributor.articles.store'), $payload)->assertRedirect();

        $article = Article::query()->where('submission_key', $payload['submission_key'])->firstOrFail();
        $this->assertSame(1, Article::query()->where('submission_key', $payload['submission_key'])->count());
        $this->assertSame(Article::DRAFT, $article->fresh()->status);

        $this->get(route('legal.contributor.articles.index'))->assertOk()->assertSee($article->title_en);
        $this->get(route('legal.contributor.articles.edit', $article))->assertOk()->assertSee('Save Draft');
        $this->get(route('legal.contributor.articles.preview', $article))
            ->assertOk()
            ->assertSee($article->title_en)
            ->assertSee('&lt;script&gt;', false)
            ->assertDontSee("<script>alert('not executable')</script>", false);
        $this->get(route('legal.public.show', $article->slug))->assertNotFound();
    }

    public function test_invalid_source_schemes_and_unpaired_source_fields_are_rejected(): void
    {
        $author = $this->approvedContributor();
        $payload = $this->payload([
            'submission_key' => (string) Str::uuid(),
            'sources_en' => [
                ['label' => 'Unsafe source', 'url' => 'javascript:alert(1)'],
            ],
        ]);

        $this->actingAs($author)
            ->from(route('legal.contributor.articles.create'))
            ->post(route('legal.contributor.articles.store'), $payload)
            ->assertSessionHasErrors('sources_en.0.url');
        $this->assertDatabaseCount('articles', 0);

        $payload['submission_key'] = (string) Str::uuid();
        $payload['sources_en'] = [['label' => 'Incomplete source', 'url' => '']];
        $this->from(route('legal.contributor.articles.create'))
            ->post(route('legal.contributor.articles.store'), $payload)
            ->assertSessionHasErrors('sources_en.0');
        $this->assertDatabaseCount('articles', 0);
    }

    public function test_stale_edit_is_rejected_and_publish_unpublish_archive_change_visibility(): void
    {
        $author = $this->approvedContributor();
        $article = $this->createArticle($author, ['slug' => 'edit-protection']);
        $payload = $this->payload([
            'slug' => $article->slug,
            'submission_key' => null,
            'version' => 1,
            'intent' => 'draft',
            'title_en' => 'Updated title for this article',
        ]);
        unset($payload['submission_key']);

        $this->actingAs($author)
            ->put(route('legal.contributor.articles.update', $article), $payload)
            ->assertRedirect();
        $this->assertSame(2, $article->fresh()->version);

        $payload['title_en'] = 'Stale second edit should not save';
        $this->from(route('legal.contributor.articles.edit', $article))
            ->put(route('legal.contributor.articles.update', $article), $payload)
            ->assertSessionHasErrors('version');
        $this->assertSame('Updated title for this article', $article->fresh()->title_en);

        $this->post(route('legal.contributor.articles.publish', $article), ['version' => 2])->assertRedirect();
        $this->assertSame(Article::PUBLISHED, $article->fresh()->status);
        $this->get(route('legal.public.show', $article->slug))->assertOk();

        $payload['version'] = 3;
        $payload['intent'] = 'update';
        $payload['title_en'] = 'Updated after publication';
        $this->put(route('legal.contributor.articles.update', $article), $payload)->assertRedirect();
        $this->assertSame(Article::PUBLISHED, $article->fresh()->status);
        $this->assertSame('Updated after publication', $article->fresh()->title_en);

        $this->post(route('legal.contributor.articles.unpublish', $article), ['version' => 4])->assertRedirect();
        $this->assertSame(Article::UNPUBLISHED, $article->fresh()->status);
        $this->get(route('legal.public.show', $article->slug))->assertNotFound();

        $this->post(route('legal.contributor.articles.archive', $article), ['version' => 5])->assertRedirect();
        $this->assertSame(Article::ARCHIVED, $article->fresh()->status);
        $this->get(route('legal.public.show', $article->slug))->assertNotFound();
    }

    public function test_dashboard_search_status_counts_and_admin_panel_boundary(): void
    {
        $author = $this->approvedContributor();
        $draft = $this->createArticle($author, ['slug' => 'dashboard-draft', 'title_en' => 'Dashboard draft item']);
        $published = $this->createArticle($author, [
            'slug' => 'dashboard-published',
            'title_en' => 'Dashboard published item',
            'status' => Article::PUBLISHED,
            'published_at' => now()->subMinute(),
        ]);
        $archived = $this->createArticle($author, [
            'slug' => 'dashboard-archived',
            'title_en' => 'Dashboard archived marker',
            'status' => Article::ARCHIVED,
            'published_at' => now()->subDay(),
        ]);

        $this->actingAs($author)
            ->get(route('legal.contributor.articles.index', ['search' => 'archived marker', 'status' => Article::ARCHIVED]))
            ->assertOk()
            ->assertSee($archived->title_en)
            ->assertDontSee($draft->title_en)
            ->assertDontSee($published->title_en)
            ->assertSee('data-article-count="draft">1', false)
            ->assertSee('data-article-count="published">1', false)
            ->assertSee('data-article-count="archived">1', false)
            ->assertDontSee('admin-workspace', false);

        $this->get('/admin/dashboard')->assertForbidden();
    }

    public function test_public_search_details_and_related_articles_only_expose_published_articles(): void
    {
        $author = $this->approvedContributor();
        $topic = Topic::query()->create([
            'slug' => 'public-safety',
            'name_en' => 'Public Safety',
            'name_bn' => 'জননিরাপত্তা',
        ]);
        $visible = $this->createArticle($author, [
            'slug' => 'published-guide',
            'title_en' => 'Published guide',
            'body_en' => "Safe body text.\n<script>alert(1)</script>",
            'status' => Article::PUBLISHED,
            'published_at' => now()->subMinute(),
            'sources_en' => [['label' => 'Example source', 'url' => 'https://example.test/source']],
        ]);
        $visible->topics()->attach($topic);

        $hiddenArticles = collect([Article::DRAFT, Article::UNPUBLISHED, Article::ARCHIVED])
            ->map(fn (string $status, int $index) => $this->createArticle($author, [
                'slug' => 'hidden-'.$status,
                'title_en' => 'Hidden '.$status.' marker',
                'status' => $status,
                'published_at' => now()->subDay(),
            ]));
        foreach ($hiddenArticles as $hidden) {
            $hidden->topics()->attach($topic);
            $this->get(route('legal.public.show', $hidden->slug))->assertNotFound();
        }

        $this->get(route('legal.public.index', ['search' => 'Hidden']))
            ->assertOk()
            ->assertDontSee('Hidden draft marker')
            ->assertSee('Browse by category')
            ->assertSee('Apply filters')
            ->assertSee('Clear filters')
            ->assertSee('sm:grid-cols-2', false)
            ->assertSee('lg:grid-cols-3', false);

        $this->get(route('legal.public.show', $visible->slug))
            ->assertOk()
            ->assertSee('Published guide')
            ->assertSee($author->name)
            ->assertSee('Updated')
            ->assertSee('&lt;script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('https://example.test/source')
            ->assertDontSee('Hidden draft marker')
            ->assertDontSee('Hidden unpublished marker')
            ->assertDontSee('Hidden archived marker');
    }

    public function test_bangla_article_slugs_are_valid_and_publicly_routable(): void
    {
        $author = $this->approvedContributor();
        $payload = $this->payload([
            'slug' => 'আইনি-অধিকার-নিরাপত্তা',
            'submission_key' => (string) Str::uuid(),
            'intent' => 'publish',
            'title_en' => 'Bangla slug article',
        ]);

        $this->actingAs($author)
            ->post(route('legal.contributor.articles.store'), $payload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $article = Article::query()->where('submission_key', $payload['submission_key'])->firstOrFail();

        $this->assertSame('আইনি-অধিকার-নিরাপত্তা', $article->slug);
        $this->get(route('legal.public.show', $article->slug))->assertOk()->assertSee('Bangla slug article');
    }

    public function test_public_category_topic_filters_and_pagination_only_include_published_rows(): void
    {
        $author = $this->approvedContributor();
        $category = ArticleCategory::query()->where('slug', 'reporting-steps')->firstOrFail();
        $topic = Topic::query()->create([
            'slug' => 'reporting-basics',
            'name_en' => 'Reporting Basics',
            'name_bn' => 'প্রতিবেদনের প্রাথমিক বিষয়',
        ]);
        $selected = $this->createArticle($author, [
            'article_category_id' => $category->getKey(),
            'slug' => 'filtered-visible-article',
            'title_en' => 'Selected published item',
            'status' => Article::PUBLISHED,
            'published_at' => now()->subMinute(),
        ]);
        $selected->topics()->attach($topic);

        $this->createArticle($author, [
            'slug' => 'other-category-visible-article',
            'title_en' => 'Other category published item',
            'status' => Article::PUBLISHED,
            'published_at' => now()->subMinute(),
        ]);
        $hidden = $this->createArticle($author, [
            'article_category_id' => $category->getKey(),
            'slug' => 'filtered-hidden-article',
            'title_en' => 'Selected unpublished item',
            'status' => Article::UNPUBLISHED,
            'published_at' => now()->subMinute(),
        ]);
        $hidden->topics()->attach($topic);

        $this->get(route('legal.public.index', ['category' => $category->slug]))
            ->assertOk()
            ->assertSee('Selected published item')
            ->assertDontSee('Other category published item')
            ->assertDontSee('Selected unpublished item');
        $this->get(route('legal.public.index', ['topic' => $topic->slug]))
            ->assertOk()
            ->assertSee('Selected published item')
            ->assertDontSee('Selected unpublished item');

        foreach (range(0, 12) as $index) {
            $this->createArticle($author, [
                'slug' => 'page-item-'.$index,
                'title_en' => 'Pagination item '.$index,
                'status' => Article::PUBLISHED,
                'published_at' => now()->subMinutes($index + 2),
            ]);
        }
        $this->get(route('legal.public.index', ['page' => 1]))
            ->assertOk()
            ->assertSee('Pagination item 0')
            ->assertDontSee('Pagination item 12');
        $this->get(route('legal.public.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('Pagination item 12')
            ->assertDontSee('Pagination item 0');
    }

    public function test_preview_does_not_overwrite_or_unpublish_a_live_article(): void
    {
        $author = $this->approvedContributor();
        $article = $this->createArticle($author, [
            'status' => Article::PUBLISHED,
            'published_at' => now()->subMinute(),
        ])->refresh();
        $before = $article->getAttributes();
        $response = $this->actingAs($author)->put(route('legal.contributor.articles.update', $article), $this->payload([
            'intent' => 'preview',
            'version' => $article->version,
            'title_en' => 'Unsaved private revision',
        ]));
        $response->assertOk()->assertSee('Unsaved private revision');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame($before, $article->fresh()->getAttributes());
        $this->get(route('legal.public.show', $article->slug))->assertOk()
            ->assertSee($article->title_en)->assertDontSee('Unsaved private revision');
    }

    public function test_generated_slug_does_not_shadow_the_topics_directory(): void
    {
        $this->actingAs($this->approvedContributor())->post(route('legal.contributor.articles.store'), $this->payload([
            'submission_key' => (string) Str::uuid(),
            'title_en' => 'Topics',
            'slug' => null,
            'intent' => 'publish',
        ]))->assertSessionHasNoErrors();
        $article = Article::query()->sole();
        $this->assertNotSame('topics', $article->slug);
        $this->get(route('legal.public.show', $article->slug))->assertOk()->assertSee($article->body_en);
    }

    public function test_non_array_sources_return_a_validation_error(): void
    {
        $this->actingAs($this->approvedContributor())->post(route('legal.contributor.articles.store'), $this->payload([
            'submission_key' => (string) Str::uuid(),
            'sources_en' => 'invalid',
        ]))->assertSessionHasErrors('sources_en');
        $this->assertDatabaseCount('articles', 0);
    }

    private function approvedContributor(): User
    {
        $user = User::factory()->create();
        ContributorApproval::query()->create([
            'user_id' => $user->getKey(),
            'approved_at' => now(),
        ]);

        return $user;
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_replace([
            'article_category_id' => ArticleCategory::query()->where('slug', 'legal-rights')->value('id'),
            'slug' => 'legal-article-test',
            'title_en' => 'A legal education article',
            'title_bn' => 'আইনি শিক্ষা বিষয়ক লেখা',
            'excerpt_en' => 'A short educational summary.',
            'excerpt_bn' => 'একটি সংক্ষিপ্ত শিক্ষামূলক সারাংশ।',
            'body_en' => 'Educational article body.',
            'body_bn' => 'শিক্ষামূলক লেখার বিষয়বস্তু।',
            'topics' => [],
            'sources_en' => [],
            'sources_bn' => [],
            'intent' => 'draft',
        ], $overrides);
    }

    /** @param array<string, mixed> $overrides */
    private function createArticle(User $author, array $overrides = []): Article
    {
        return Article::query()->create(array_replace([
            'article_category_id' => ArticleCategory::query()->where('slug', 'legal-rights')->value('id'),
            'author_id' => $author->getKey(),
            'slug' => 'article-'.Str::lower(Str::random(10)),
            'status' => Article::DRAFT,
            'title_en' => 'A visibility test article',
            'body_en' => 'Visibility test body.',
        ], $overrides));
    }
}
