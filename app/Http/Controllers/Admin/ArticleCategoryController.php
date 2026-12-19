<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\LegalAwareness\ArticleCategoryRequest;
use App\Models\ArticleCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ArticleCategoryController extends Controller
{
    public function index(): View
    {
        return view('admin.legal-awareness.taxonomy', [
            'taxonomy' => 'categories',
            'items' => ArticleCategory::query()->withCount('articles')->orderBy('name_en')->get(),
        ]);
    }

    public function store(ArticleCategoryRequest $request): RedirectResponse
    {
        ArticleCategory::query()->create($request->validated());

        return back()->with('success', __('legal.admin.categories.created'));
    }

    public function update(ArticleCategoryRequest $request, ArticleCategory $category): RedirectResponse
    {
        $category->update($request->validated());

        return back()->with('success', __('legal.admin.categories.updated'));
    }

    public function destroy(ArticleCategory $category): RedirectResponse
    {
        if ($category->articles()->exists()) {
            return back()->withErrors(['category' => __('legal.admin.categories.in_use')]);
        }

        $category->delete();

        return back()->with('success', __('legal.admin.categories.deleted'));
    }
}
