<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\LegalAwareness\TopicRequest;
use App\Models\Topic;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class TopicController extends Controller
{
    public function index(): View
    {
        return view('admin.legal-awareness.taxonomy', [
            'taxonomy' => 'topics',
            'items' => Topic::query()->withCount(['articles', 'subscriptions'])->orderBy('name_en')->get(),
        ]);
    }

    public function store(TopicRequest $request): RedirectResponse
    {
        Topic::query()->create($request->validated());

        return back()->with('success', __('legal.admin.topics.created'));
    }

    public function update(TopicRequest $request, Topic $topic): RedirectResponse
    {
        $topic->update($request->validated());

        return back()->with('success', __('legal.admin.topics.updated'));
    }

    public function destroy(Topic $topic): RedirectResponse
    {
        if ($topic->articles()->exists() || $topic->subscriptions()->exists()) {
            return back()->withErrors(['topic' => __('legal.admin.topics.in_use')]);
        }

        $topic->delete();

        return back()->with('success', __('legal.admin.topics.deleted'));
    }
}
