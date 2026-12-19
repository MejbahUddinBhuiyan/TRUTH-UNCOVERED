<?php

namespace App\Jobs;

use App\Models\Article;
use App\Models\ArticleNotificationDelivery;
use App\Models\User;
use App\Notifications\LegalAwareness\ArticlePublishedNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SendArticlePublishedNotifications implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public function __construct(public readonly int $articleId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 30, 90, 180];
    }

    public function handle(): void
    {
        if (! Article::query()->publiclyVisible()->whereKey($this->articleId)->exists()) {
            return;
        }

        $userIds = DB::table('topic_subscriptions')
            ->join('article_topic', 'article_topic.topic_id', '=', 'topic_subscriptions.topic_id')
            ->where('article_topic.article_id', $this->articleId)
            ->distinct()
            ->orderBy('topic_subscriptions.user_id')
            ->pluck('topic_subscriptions.user_id');

        foreach ($userIds as $userId) {
            $this->notifyFollower((int) $userId);
        }
    }

    private function notifyFollower(int $userId): void
    {
        DB::transaction(function () use ($userId): void {
            $article = Article::query()
                ->whereKey($this->articleId)
                ->lockForUpdate()
                ->first();

            if ($article === null
                || $article->status !== Article::PUBLISHED
                || $article->published_at === null
                || $article->published_at->isFuture()) {
                return;
            }

            $user = User::query()->find($userId);
            if ($user === null) {
                return;
            }

            $stillFollowsArticleTopic = DB::table('topic_subscriptions')
                ->join('article_topic', 'article_topic.topic_id', '=', 'topic_subscriptions.topic_id')
                ->where('article_topic.article_id', $this->articleId)
                ->where('topic_subscriptions.user_id', $userId)
                ->exists();

            if (! $stillFollowsArticleTopic) {
                return;
            }

            $notification = new ArticlePublishedNotification($this->articleId);
            $notification->id = (string) Str::uuid();
            $delivery = ArticleNotificationDelivery::query()->firstOrCreate(
                ['article_id' => $this->articleId, 'user_id' => $userId],
                ['notification_id' => $notification->id]
            );

            if (! $delivery->wasRecentlyCreated) {
                return;
            }

            $user->notify($notification);
            $delivery->forceFill(['sent_at' => now()])->save();
        });
    }
}
