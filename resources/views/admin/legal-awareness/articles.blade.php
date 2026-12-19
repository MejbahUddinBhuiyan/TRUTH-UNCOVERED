@extends('layouts.admin')

@section('title', __('legal.admin.articles.title').' — Truth Uncovered')

@section('content')
@php $input = 'w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm focus:border-[#07655d] focus:outline-none focus:ring-2 focus:ring-[#07655d]/30'; @endphp
<div class="space-y-6">
    <header>
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-3xl font-extrabold">{{ __('legal.admin.articles.title') }}</h1>
                <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">{{ __('legal.admin.articles.subtitle') }}</p>
            </div>
            <a href="{{ route('legal.contributor.articles.create') }}" class="inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054e48]">{{ __('legal.editor.create') }}</a>
        </div>
    </header>

    @if (session('success'))<p role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-semibold text-emerald-800">{{ session('success') }}</p>@endif
    @if ($errors->any())<div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-800"><ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach (\App\Models\Article::STATUSES as $status)
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <p class="text-xs font-semibold text-slate-600">{{ __('legal.status.'.$status) }}</p>
                <p class="mt-1 text-2xl font-extrabold text-[#07655d]">{{ (int) ($counts[$status] ?? 0) }}</p>
            </div>
        @endforeach
    </div>

    <form method="GET" class="grid gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:grid-cols-2 xl:grid-cols-4">
        <div class="md:col-span-2">
            <label for="article-search" class="mb-2 block text-sm font-semibold">{{ __('legal.admin.articles.search') }}</label>
            <input id="article-search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="150" class="{{ $input }}">
        </div>
        <div>
            <label for="article-status" class="mb-2 block text-sm font-semibold">{{ __('legal.admin.articles.status') }}</label>
            <select id="article-status" name="status" class="{{ $input }}">
                <option value="">{{ __('legal.admin.common.all') }}</option>
                @foreach (\App\Models\Article::STATUSES as $status)
                    <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ __('legal.status.'.$status) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="article-category" class="mb-2 block text-sm font-semibold">{{ __('legal.admin.articles.category') }}</label>
            <select id="article-category" name="category" class="{{ $input }}">
                <option value="">{{ __('legal.admin.common.all') }}</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) ($filters['category'] ?? '') === (string) $category->id)>{{ $category->localized('name') }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="article-topic" class="mb-2 block text-sm font-semibold">{{ __('legal.admin.articles.topic') }}</label>
            <select id="article-topic" name="topic" class="{{ $input }}">
                <option value="">{{ __('legal.admin.common.all') }}</option>
                @foreach ($topics as $topic)
                    <option value="{{ $topic->id }}" @selected((string) ($filters['topic'] ?? '') === (string) $topic->id)>{{ $topic->localized('name') }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex flex-wrap items-end gap-3 md:col-span-2 xl:col-span-4">
            <button type="submit" class="inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054e48]">{{ __('legal.admin.common.apply') }}</button>
            <a href="{{ route('admin.legal-awareness.articles.index') }}" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-5 py-3 text-sm font-bold hover:bg-slate-50">{{ __('legal.admin.common.clear') }}</a>
        </div>
    </form>

    <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <ul class="divide-y divide-slate-100">
            @forelse ($articles as $article)
                <li class="flex flex-col gap-3 p-5 lg:flex-row lg:items-center lg:justify-between">
                    <div class="min-w-0">
                        <p class="break-words text-lg font-extrabold">{{ $article->localized('title') }}</p>
                        @if ($article->title_bn && app()->getLocale() !== 'bn')<p class="mt-1 text-sm text-slate-600" lang="bn">{{ $article->title_bn }}</p>@endif
                        <p class="mt-1 text-sm text-slate-600">
                            {{ $article->category?->localized('name') ?? '—' }}
                            &middot; {{ __('legal.admin.articles.by', ['name' => $article->author?->name ?? __('legal.admin.articles.former_author')]) }}
                            &middot; {{ __('legal.admin.articles.updated', ['date' => $article->updated_at?->copy()->timezone('Asia/Dhaka')->format('d M Y')]) }}
                        </p>
                        @if ($article->topics->isNotEmpty())
                            <div class="mt-2 flex flex-wrap gap-2">
                                @foreach ($article->topics as $topic)<span class="rounded-full bg-[#eff7f2] px-3 py-1 text-xs font-semibold text-[#075e56]">{{ $topic->localized('name') }}</span>@endforeach
                            </div>
                        @endif
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="w-fit rounded-full border border-slate-200 bg-slate-50 px-3 py-1 text-xs font-bold">{{ __('legal.status.'.$article->status) }}</span>
                        <a href="{{ route('legal.contributor.articles.edit', $article) }}" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-4 py-2 text-sm font-bold hover:bg-slate-50">{{ __('legal.editor.edit') }}</a>
                    </div>
                </li>
            @empty
                <li class="p-8 text-center"><p class="font-bold">{{ __('legal.admin.articles.empty') }}</p></li>
            @endforelse
        </ul>
    </section>
    {{ $articles->links() }}
</div>
@endsection
