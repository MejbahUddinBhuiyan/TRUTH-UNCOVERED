@extends('layouts.site')

@section('title', __('legal.public.title').' — Truth Uncovered')
@section('meta_description', __('legal.public.intro'))

@section('content')
@php $input = 'w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm focus:border-[#07655d] focus:outline-none focus:ring-2 focus:ring-[#07655d]/30'; @endphp
<section class="bg-gradient-to-br from-[#f7faf7] via-[#f1f8f4] to-[#e2f0e9]">
    <div class="mx-auto max-w-7xl px-5 py-14 sm:py-20">
        <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#07655d]">{{ __('legal.public.nav') }}</p>
        <h1 class="mt-4 text-4xl font-extrabold tracking-tight text-[#102f3a] sm:text-5xl">{{ __('legal.public.title') }}</h1>
        <p class="mt-5 max-w-3xl text-lg leading-8 text-slate-600">{{ __('legal.public.intro') }}</p>
    </div>
</section>

<section class="mx-auto max-w-7xl space-y-8 px-5 py-10">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-2xl font-extrabold text-[#102f3a]">{{ __('legal.topics.title') }}</h2>
        <a href="{{ route('legal.topics.index') }}" class="rounded-xl border border-[#07655d] px-4 py-2 text-sm font-bold text-[#07655d] hover:bg-[#eff7f2]">{{ __('legal.topics.browse') }}</a>
    </div>
    <section aria-labelledby="article-categories-heading">
        <h2 id="article-categories-heading" class="text-2xl font-extrabold text-[#102f3a]">{{ __('legal.public.browse_categories') }}</h2>
        <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($categories as $category)
                <a href="{{ route('legal.public.index', ['category' => $category->slug]) }}" class="rounded-2xl border bg-white p-5 shadow-sm transition hover:border-[#07655d] {{ ($filters['category'] ?? '') === $category->slug ? 'border-[#07655d] ring-2 ring-[#07655d]/20' : 'border-slate-200' }}">
                    <h3 class="font-extrabold text-[#102f3a]">{{ $category->localized('name') }}</h3>
                    <p class="mt-2 text-sm text-slate-600">{{ $category->localized('description') }}</p>
                    <p class="mt-3 text-xs font-semibold text-[#07655d]">{{ __('legal.public.article_count', ['count' => $category->published_articles_count]) }}</p>
                </a>
            @endforeach
        </div>
    </section>

    <form method="GET" action="{{ route('legal.public.index') }}" class="grid gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:grid-cols-2 xl:grid-cols-4">
        <div class="md:col-span-2">
            <label for="article-search" class="mb-2 block text-sm font-semibold">{{ __('legal.public.search') }}</label>
            <input id="article-search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="150" class="{{ $input }}">
        </div>
        <div>
            <label for="article-category" class="mb-2 block text-sm font-semibold">{{ __('legal.public.category') }}</label>
            <select id="article-category" name="category" class="{{ $input }}">
                <option value="">{{ __('legal.public.all_categories') }}</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->slug }}" @selected(($filters['category'] ?? '') === $category->slug)>{{ $category->localized('name') }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="article-topic" class="mb-2 block text-sm font-semibold">{{ __('legal.public.topic') }}</label>
            <select id="article-topic" name="topic" class="{{ $input }}">
                <option value="">{{ __('legal.public.all_topics') }}</option>
                @foreach ($topics as $topic)
                    <option value="{{ $topic->slug }}" @selected(($filters['topic'] ?? '') === $topic->slug)>{{ $topic->localized('name') }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex flex-wrap gap-3 md:col-span-2 xl:col-span-4">
            <button type="submit" class="inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054f49]">{{ __('legal.public.apply') }}</button>
            <a href="{{ route('legal.public.index') }}" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-5 py-3 text-sm font-bold hover:bg-slate-50">{{ __('legal.public.clear') }}</a>
        </div>
    </form>

    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($articles as $article)
            <article class="flex flex-col rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <p class="text-xs font-bold uppercase tracking-wide text-[#07655d]">{{ $article->category?->localized('name') }}</p>
                <h2 class="mt-3 text-xl font-extrabold leading-7 text-[#102f3a]">
                    <a href="{{ route('legal.public.show', $article->slug) }}" class="hover:text-[#07655d]">{{ $article->localized('title') }}</a>
                </h2>
                <p class="mt-3 flex-1 whitespace-pre-line break-words leading-7 text-slate-600">{{ $article->localized('excerpt') ?? \Illuminate\Support\Str::limit($article->localized('body'), 180) }}</p>
                @if ($article->topics->isNotEmpty())
                    <div class="mt-4 flex flex-wrap gap-2">
                        @foreach ($article->topics as $topic)<span class="rounded-full bg-[#eff7f2] px-3 py-1 text-xs font-semibold text-[#075e56]">{{ $topic->localized('name') }}</span>@endforeach
                    </div>
                @endif
                <a href="{{ route('legal.public.show', $article->slug) }}" class="mt-5 inline-flex min-h-11 items-center font-bold text-[#07655d] underline">{{ __('legal.public.read') }} <span class="ml-2" aria-hidden="true">&rarr;</span></a>
            </article>
        @empty
            <p class="rounded-2xl border border-slate-200 bg-white p-8 text-slate-600 sm:col-span-2 lg:col-span-3">{{ __('legal.public.empty') }}</p>
        @endforelse
    </div>
    {{ $articles->links() }}
</section>
@endsection
