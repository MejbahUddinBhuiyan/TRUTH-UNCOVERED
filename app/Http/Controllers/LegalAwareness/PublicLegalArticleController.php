<?php

namespace App\Http\Controllers\LegalAwareness;

use App\Http\Controllers\Controller;
use App\Http\Requests\LegalAwareness\PublicArticleFilterRequest;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Topic;
use App\Rules\SafeExternalUrl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;

class PublicLegalArticleController extends Controller
{
    public function index(PublicArticleFilterRequest $request): View
    {
        $filters = $request->filters();
        $query = Article::query()->publiclyVisible()->with(['category', 'topics']);

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $pattern = '%'.$search.'%';
            $query->where(fn (Builder $articles) => $articles
                ->where('title_en', 'like', $pattern)
                ->orWhere('title_bn', 'like', $pattern)
                ->orWhere('excerpt_en', 'like', $pattern)
                ->orWhere('excerpt_bn', 'like', $pattern)
                ->orWhere('body_en', 'like', $pattern)
                ->orWhere('body_bn', 'like', $pattern));
        }
        if (filled($filters['category'] ?? null)) {
            $query->whereHas('category', fn (Builder $category) => $category->where('slug', $filters['category']));
        }
        if (filled($filters['topic'] ?? null)) {
            $query->whereHas('topics', fn (Builder $topics) => $topics->where('slug', $filters['topic']));
        }

        return view('legal-awareness.public-index', [
            'articles' => $query->orderByDesc('published_at')->orderByDesc('id')->paginate(12)->withQueryString(),
            'categories' => ArticleCategory::query()
                ->withCount(['articles as published_articles_count' => fn (Builder $articles) => $articles->publiclyVisible()])
                ->orderBy('name_en')->get(),
            'topics' => Topic::query()
                ->whereHas('articles', fn (Builder $articles) => $articles->publiclyVisible())
                ->orderBy('name_en')->get(),
            'filters' => $filters,
        ]);
    }

    public function show(string $slug): View
    {
        $article = Article::query()->publiclyVisible()
            ->where('slug', $slug)
            ->with(['category', 'topics', 'author:id,name'])
            ->firstOrFail();

        $related = Article::query()->publiclyVisible()
            ->where('id', '<>', $article->getKey())
            ->where(function (Builder $query) use ($article): void {
                $query->where('article_category_id', $article->article_category_id);
                $topicIds = $article->topics->modelKeys();
                if ($topicIds !== []) {
                    $query->orWhereHas('topics', fn (Builder $topics) => $topics->whereIn('topics.id', $topicIds));
                }
            })
            ->with(['category', 'topics'])
            ->orderByDesc('published_at')
            ->limit(3)
            ->get();

        $sourceLocale = app()->getLocale();
        $sources = $article->getAttribute('sources_'.$sourceLocale);
        if (blank($sources) && $sourceLocale === 'bn') {
            $sources = $article->sources_en;
        }
        $sources = collect(is_array($sources) ? $sources : [])
            ->filter(fn ($source): bool => is_array($source)
                && filled($source['label'] ?? null)
                && SafeExternalUrl::isSafe($source['url'] ?? null))
            ->values();

        $followedTopicIds = auth()->check()
            ? auth()->user()->followedTopics()->pluck('topics.id')->map(static fn ($id): int => (int) $id)->all()
            : [];

        return view('legal-awareness.public-show', compact('article', 'related', 'sources', 'followedTopicIds'));
    }
}
