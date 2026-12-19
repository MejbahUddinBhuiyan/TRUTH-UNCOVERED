<?php

namespace App\Http\Controllers\LegalAwareness;

use App\Http\Controllers\Controller;
use App\Models\Topic;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TopicSubscriptionController extends Controller
{
    public function index(): View
    {
        $topics = Topic::query()
            ->whereHas('articles', fn (Builder $articles) => $articles->publiclyVisible())
            ->withCount(['articles as published_articles_count' => fn (Builder $articles) => $articles->publiclyVisible()])
            ->with(['articles' => fn ($articles) => $articles->publiclyVisible()->orderByDesc('published_at')->limit(3)])
            ->orderBy('name_en')
            ->get();
        $followedTopicIds = auth()->check()
            ? auth()->user()->followedTopics()->pluck('topics.id')->map(static fn ($id): int => (int) $id)->all()
            : [];

        return view('legal-awareness.topics-index', compact('topics', 'followedTopicIds'));
    }

    public function followed(Request $request): View
    {
        $topics = $request->user()->followedTopics()
            ->withCount(['articles as published_articles_count' => fn (Builder $articles) => $articles->publiclyVisible()])
            ->with(['articles' => fn ($articles) => $articles->publiclyVisible()->with('category')->orderByDesc('published_at')])
            ->orderBy('name_en')
            ->paginate(12);

        return view('legal-awareness.followed-topics', compact('topics'));
    }

    public function follow(Request $request, Topic $topic): RedirectResponse
    {
        $request->user()->followedTopics()->syncWithoutDetaching([$topic->getKey()]);

        return back()->with('success', __('legal.topics.followed'));
    }

    public function unfollow(Request $request, Topic $topic): RedirectResponse
    {
        $request->user()->followedTopics()->detach($topic->getKey());

        return back()->with('success', __('legal.topics.unfollowed'));
    }
}
