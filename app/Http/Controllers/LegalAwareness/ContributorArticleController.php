<?php

namespace App\Http\Controllers\LegalAwareness;

use App\Http\Controllers\Controller;
use App\Http\Requests\LegalAwareness\ArticleActionRequest;
use App\Http\Requests\LegalAwareness\ContributorArticleFilterRequest;
use App\Http\Requests\LegalAwareness\SaveArticleRequest;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Topic;
use App\Rules\SafeExternalUrl;
use App\Services\LegalAwareness\ArticlePublishingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ContributorArticleController extends Controller
{
    public function __construct(private readonly ArticlePublishingService $articles) {}

    public function index(ContributorArticleFilterRequest $request): View
    {
        $filters = $request->filters();
        $baseQuery = Article::query();
        if (! request()->user()->isAdmin()) {
            $baseQuery->where('author_id', request()->user()->getKey());
        }
        $counts = (clone $baseQuery)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $query = (clone $baseQuery)->with(['category', 'topics']);
        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $pattern = '%'.$search.'%';
            $query->where(fn ($articles) => $articles
                ->where('title_en', 'like', $pattern)
                ->orWhere('title_bn', 'like', $pattern)
                ->orWhere('slug', 'like', $pattern));
        }
        $articles = $query->latest('updated_at')->latest('id')->paginate(15)->withQueryString();

        return view('legal-awareness.contributor-index', [
            'articles' => $articles,
            'counts' => $counts,
            'filters' => $filters,
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Article::class);

        return $this->form(new Article, (string) old('submission_key', Str::uuid()));
    }

    public function store(SaveArticleRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $article = $this->articles->create($request->user(), $data);

        return $this->afterSave($article, $data['intent']);
    }

    public function edit(Article $article): View
    {
        Gate::authorize('update', $article);

        return $this->form($article->load(['topics']), null);
    }

    public function update(SaveArticleRequest $request, Article $article): RedirectResponse|Response
    {
        $data = $request->validated();
        $article = $this->articles->update($request->user(), $article, $data);
        if ($data['intent'] === 'preview') {
            return $this->preview($article);
        }

        return $this->afterSave($article, $data['intent']);
    }

    public function preview(Article $article): Response
    {
        Gate::authorize('view', $article);
        $article->loadMissing(['category', 'topics']);

        return response()->view('legal-awareness.preview', [
            'article' => $article,
            'sources' => $this->sources($article),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function publish(ArticleActionRequest $request, Article $article): RedirectResponse
    {
        $article = $this->articles->transition($request->user(), $article, 'publish', (int) $request->validated('version'));

        return redirect()->route('legal.public.show', $article->slug)->with('success', __('legal.messages.published'));
    }

    public function unpublish(ArticleActionRequest $request, Article $article): RedirectResponse
    {
        $this->articles->transition($request->user(), $article, 'unpublish', (int) $request->validated('version'));

        return redirect()->route('legal.contributor.articles.index')->with('success', __('legal.messages.unpublished'));
    }

    public function archive(ArticleActionRequest $request, Article $article): RedirectResponse
    {
        $this->articles->transition($request->user(), $article, 'archive', (int) $request->validated('version'));

        return redirect()->route('legal.contributor.articles.index')->with('success', __('legal.messages.archived'));
    }

    private function form(Article $article, ?string $submissionKey): View
    {
        return view('legal-awareness.article-form', [
            'article' => $article,
            'categories' => ArticleCategory::query()->orderBy('name_en')->get(),
            'topics' => Topic::query()->orderBy('name_en')->get(),
            'submissionKey' => $submissionKey,
        ]);
    }

    private function afterSave(Article $article, string $intent): RedirectResponse
    {
        if ($intent === 'preview') {
            return redirect()->route('legal.contributor.articles.preview', $article)
                ->with('success', __('legal.messages.preview_saved'));
        }
        if ($intent === 'publish' && $article->status === Article::PUBLISHED) {
            return redirect()->route('legal.public.show', $article->slug)
                ->with('success', __('legal.messages.published'));
        }
        if ($intent === 'update' && $article->status === Article::PUBLISHED) {
            return redirect()->route('legal.public.show', $article->slug)
                ->with('success', __('legal.messages.updated'));
        }
        if ($intent === 'update') {
            return redirect()->route('legal.contributor.articles.edit', $article)
                ->with('success', __('legal.messages.updated'));
        }

        return redirect()->route('legal.contributor.articles.edit', $article)
            ->with('success', __('legal.messages.draft_saved'));
    }

    /** @return array<int, array{label: string, url: string}> */
    private function sources(Article $article): array
    {
        $sources = $article->getAttribute('sources_'.app()->getLocale());
        if (blank($sources) && app()->getLocale() === 'bn') {
            $sources = $article->sources_en;
        }

        return collect(is_array($sources) ? $sources : [])
            ->filter(fn ($source): bool => is_array($source)
                && filled($source['label'] ?? null)
                && SafeExternalUrl::isSafe($source['url'] ?? null))
            ->values()
            ->all();
    }
}
