<?php

namespace Tests\Feature\LegalAwareness;

use App\Jobs\SendArticlePublishedNotifications;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\ArticleNotificationDelivery;
use App\Models\Topic;
use App\Models\User;
use App\Notifications\LegalAwareness\ArticlePublishedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ArticleFollowingAndNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_follow_from_topic_list_and_article_page_idempotently_and_only_see_their_topics(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $topic = $this->topic('community-records', 'Community Records');
        $otherTopic = $this->topic('safe-planning', 'Safe Planning');
        $article = $this->article($topic, 'public-records-guide', 'Public records guide');
        $hiddenArticle = $this->article($topic, 'draft-records-guide', 'Private draft records guide', Article::DRAFT);
        $otherArticle = $this->article($otherTopic, 'other-followed-guide', 'Other user guide');

        $this->get(route('legal.topics.index'))
            ->assertOk()
            ->assertSee(__('legal.topics.login_prompt'));
        $this->get(route('legal.public.show', $article->slug))
            ->assertOk()
            ->assertSee(__('legal.topics.login_prompt'));

        $this->actingAs($user)
            ->get(route('legal.public.show', $article->slug))
            ->assertOk()
            ->assertSee(__('legal.topics.follow'))
            ->assertSee('name="_token"', false);

        $this->from(route('legal.public.show', $article->slug))
            ->post(route('legal.topics.follow', $topic))
            ->assertRedirect();
        $this->from(route('legal.topics.index'))
            ->get(route('legal.topics.index'))
            ->assertOk()
            ->assertSee(__('legal.topics.unfollow'));
        $this->from(route('legal.topics.index'))
            ->post(route('legal.topics.follow', $topic))
            ->assertRedirect();
        $this->assertDatabaseCount('topic_subscriptions', 1);

        $this->actingAs($otherUser)->post(route('legal.topics.follow', $otherTopic));

        $this->actingAs($user)
            ->get(route('legal.followed-topics.index'))
            ->assertOk()
            ->assertSee($topic->name_en)
            ->assertSee($article->title_en)
            ->assertDontSee($hiddenArticle->title_en)
            ->assertDontSee($otherTopic->name_en)
            ->assertDontSee($otherArticle->title_en);

        $this->delete(route('legal.topics.unfollow', $topic))->assertRedirect();
        $this->delete(route('legal.topics.unfollow', $topic))->assertRedirect();
        $this->assertDatabaseMissing('topic_subscriptions', [
            'user_id' => $user->getKey(),
            'topic_id' => $topic->getKey(),
        ]);

        $route = Route::getRoutes()->getByName('legal.topics.follow');
        $this->assertNotNull($route);
        $this->assertContains('POST', $route->methods());
        $this->assertContains('auth', $route->gatherMiddleware());
        $this->assertContains('web', $route->gatherMiddleware());
    }

    public function test_queued_delivery_deduplicates_a_user_following_multiple_topics_and_is_safe_to_retry(): void
    {
        $user = User::factory()->create();
        $topics = collect([
            $this->topic('rights-topic', 'Rights topic'),
            $this->topic('reporting-topic', 'Reporting topic'),
            $this->topic('safety-topic', 'Safety topic'),
        ]);
        $article = $this->article($topics[0], 'multi-topic-article', 'Multi-topic article');
        $article->topics()->sync($topics->pluck('id')->all());
        $user->followedTopics()->sync($topics->pluck('id')->all());

        $job = new SendArticlePublishedNotifications((int) $article->getKey());
        $job->handle();
        $job->handle();

        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseCount('article_notification_deliveries', 1);
        $delivery = ArticleNotificationDelivery::query()->sole();
        $this->assertSame($article->getKey(), $delivery->article_id);
        $this->assertSame($user->getKey(), $delivery->user_id);
        $this->assertNotNull($delivery->sent_at);

        $notification = DB::table('notifications')->sole();
        $this->assertSame(ArticlePublishedNotification::class, $notification->type);
        $this->assertSame($notification->id, $delivery->notification_id);
        $this->assertSame([
            'article_id' => $article->getKey(),
        ], json_decode($notification->data, true, flags: JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString($article->title_en, $notification->data);
    }

    public function test_job_rechecks_publication_and_follow_status_before_delivery(): void
    {
        $user = User::factory()->create();
        $topic = $this->topic('job-recheck', 'Job recheck');
        $withdrawn = $this->article($topic, 'withdrawn-before-job', 'Withdrawn before job');
        $withdrawn->forceFill(['status' => Article::UNPUBLISHED])->save();
        (new SendArticlePublishedNotifications((int) $withdrawn->getKey()))->handle();
        $this->assertDatabaseCount('notifications', 0);

        $unfollowed = $this->article($topic, 'unfollowed-before-job', 'Unfollowed before job');
        $user->followedTopics()->attach($topic);
        $user->followedTopics()->detach($topic);
        (new SendArticlePublishedNotifications((int) $unfollowed->getKey()))->handle();

        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('article_notification_deliveries', 0);
    }

    public function test_notification_ownership_mark_read_and_withdrawn_article_privacy(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $topic = $this->topic('notification-safety', 'Notification safety');

        $article = $this->article($topic, 'available-notification-article', 'Available notification article');
        $owner->followedTopics()->attach($topic);
        (new SendArticlePublishedNotifications((int) $article->getKey()))->handle();
        $notificationId = $owner->notifications()->sole()->getKey();

        $this->actingAs($otherUser)
            ->get(route('legal.notifications.index'))
            ->assertOk()
            ->assertDontSee('Available notification article');
        $this->get(route('legal.notifications.open', $notificationId))->assertNotFound();
        $this->post(route('legal.notifications.read', $notificationId))->assertNotFound();

        $this->actingAs($owner)
            ->get(route('legal.notifications.index'))
            ->assertOk()
            ->assertSee(__('legal.notifications.article_published'))
            ->assertDontSee('Available notification article');
        $this->get(route('legal.notifications.open', $notificationId))
            ->assertRedirect(route('legal.public.show', $article->slug));
        $this->post(route('legal.notifications.read', $notificationId))->assertRedirect();
        $this->assertNotNull($owner->notifications()->whereKey($notificationId)->firstOrFail()->read_at);

        $withdrawn = $this->article($topic, 'withdrawn-notification-article', 'Secret withdrawn article title');
        (new SendArticlePublishedNotifications((int) $withdrawn->getKey()))->handle();
        $withdrawnNotification = $owner->notifications()->get()->first(
            fn ($notification) => (int) ($notification->data['article_id'] ?? 0) === (int) $withdrawn->getKey()
        );
        $this->assertNotNull($withdrawnNotification);
        $withdrawnNotificationId = $withdrawnNotification->getKey();
        $withdrawn->forceFill(['status' => Article::ARCHIVED])->save();

        $this->get(route('legal.notifications.open', $withdrawnNotificationId))
            ->assertOk()
            ->assertSee(__('legal.notifications.unavailable_body'))
            ->assertDontSee($withdrawn->title_en)
            ->assertDontSee($withdrawn->body_en);
    }

    private function topic(string $slug, string $name): Topic
    {
        return Topic::query()->create([
            'slug' => $slug,
            'name_en' => $name,
            'name_bn' => 'কাল্পনিক বিষয়',
        ]);
    }

    private function article(Topic $topic, string $slug, string $title, string $status = Article::PUBLISHED): Article
    {
        $author = User::factory()->create();
        $article = Article::query()->create([
            'article_category_id' => ArticleCategory::query()->where('slug', 'legal-rights')->value('id'),
            'author_id' => $author->getKey(),
            'slug' => $slug,
            'status' => $status,
            'published_at' => $status === Article::PUBLISHED ? now()->subMinute() : null,
            'title_en' => $title,
            'title_bn' => 'কাল্পনিক লেখা',
            'excerpt_en' => 'A fictional sample excerpt.',
            'body_en' => 'A fictional sample body.',
            'body_bn' => 'কাল্পনিক নমুনা বিষয়বস্তু।',
        ]);
        $article->topics()->attach($topic);

        return $article;
    }
}
