<?php

namespace App\Notifications\LegalAwareness;

use Illuminate\Notifications\Notification;

class ArticlePublishedNotification extends Notification
{
    public function __construct(public readonly int $articleId) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{article_id: int}
     */
    public function toDatabase(object $notifiable): array
    {
        return ['article_id' => $this->articleId];
    }
}
