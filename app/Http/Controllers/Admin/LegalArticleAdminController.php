<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\LegalAwareness\LegalArticleFilterRequest;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Topic;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class LegalArticleAdminController extends Controller
{
    public function index(LegalArticleFilterRequest $request): View
    {
        Gate::authorize('viewAny', Article::class);
        $filters = $request->filters();

        $query = Article::query()->with(['category:id,name_en,name_bn', 'author:id,name', 'topics:id,name_en,name_bn']);
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $pattern = '%'.$search.'%';
            $query->where(fn ($builder) => $builder
                ->where('title_en', 'like', $pattern)
                ->orWhere('title_bn', 'like', $pattern)
                ->orWhere('slug', 'like', $pattern));
        }
        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }
        if (filled($filters['category'] ?? null)) {
            $query->where('article_category_id', $filters['category']);
        }
        if (filled($filters['topic'] ?? null)) {
            $query->whereHas('topics', fn ($topics) => $topics->whereKey($filters['topic']));
        }

        return view('admin.legal-awareness.articles', [
            'articles' => $query->latest('updated_at')->latest('id')->paginate(15)->withQueryString(),
            'filters' => $filters,
            'categories' => ArticleCategory::query()->orderBy('name_en')->get(['id', 'name_en', 'name_bn']),
            'topics' => Topic::query()->orderBy('name_en')->get(['id', 'name_en', 'name_bn']),
            'counts' => Article::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }
}
