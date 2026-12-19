<?php

namespace App\Http\Controllers\LegalAwareness;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Notifications\LegalAwareness\ArticlePublishedNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\View\View;

class ArticleNotificationController extends Controller
{
    public function index(Request $request): View
    {
        $notifications = $request->user()->notifications()
            ->where('type', ArticlePublishedNotification::class)
            ->latest()
            ->paginate(20);

        return view('legal-awareness.notifications-index', compact('notifications'));
    }

    public function open(Request $request, string $notification): RedirectResponse|View
    {
        $record = $this->ownedNotification($request, $notification);
        abort_unless($record->type === ArticlePublishedNotification::class, 404);

        $articleId = filter_var($record->data['article_id'] ?? null, FILTER_VALIDATE_INT);
        abort_if($articleId === false || $articleId === null, 404);

        $article = Article::query()->publiclyVisible()->whereKey($articleId)->first();
        if ($article === null) {
            $record->markAsRead();

            return view('legal-awareness.notification-unavailable');
        }

        $record->markAsRead();

        return redirect()->route('legal.public.show', $article->slug);
    }

    public function markAsRead(Request $request, string $notification): RedirectResponse
    {
        $this->ownedNotification($request, $notification)->markAsRead();

        return back()->with('success', __('legal.notifications.marked_read'));
    }

    private function ownedNotification(Request $request, string $id): DatabaseNotification
    {
        return $request->user()->notifications()->whereKey($id)->firstOrFail();
    }
}
