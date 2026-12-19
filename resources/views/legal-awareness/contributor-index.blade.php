@extends('layouts.site')

@section('title', __('legal.contributor.title').' — Truth Uncovered')

@section('content')
@php $input = 'w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm focus:border-[#07655d] focus:outline-none focus:ring-2 focus:ring-[#07655d]/30'; @endphp
<section class="mx-auto max-w-7xl space-y-6 px-5 py-10">
    <header class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-3xl font-extrabold text-[#102f3a]">{{ __('legal.contributor.title') }}</h1>
            <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">{{ __('legal.contributor.intro') }}</p>
        </div>
        <a href="{{ route('legal.contributor.articles.create') }}" class="inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054f49]">{{ __('legal.contributor.create') }}</a>
    </header>

    @if (session('success'))<p role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-semibold text-emerald-800">{{ session('success') }}</p>@endif
    @if ($errors->any())<div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-800"><ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <div class="grid gap-3 sm:grid-cols-3">
        @foreach ([\App\Models\Article::DRAFT, \App\Models\Article::PUBLISHED, \App\Models\Article::ARCHIVED] as $status)
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <p class="text-xs font-semibold text-slate-600">{{ __('legal.status.'.$status) }}</p>
                <p class="mt-1 text-2xl font-extrabold text-[#07655d]" data-article-count="{{ $status }}">{{ (int) ($counts[$status] ?? 0) }}</p>
            </div>
        @endforeach
    </div>

    <form method="GET" class="grid gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:grid-cols-3">
        <div class="md:col-span-2">
            <label for="my-article-search" class="mb-2 block text-sm font-semibold">{{ __('legal.contributor.search') }}</label>
            <input id="my-article-search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="150" class="{{ $input }}">
        </div>
        <div>
            <label for="my-article-status" class="mb-2 block text-sm font-semibold">{{ __('legal.contributor.status') }}</label>
            <select id="my-article-status" name="status" class="{{ $input }}">
                <option value="">{{ __('legal.contributor.all_statuses') }}</option>
                @foreach (\App\Models\Article::STATUSES as $status)
                    <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ __('legal.status.'.$status) }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex flex-wrap gap-3 md:col-span-3">
            <button type="submit" class="inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054f49]">{{ __('legal.contributor.apply') }}</button>
            <a href="{{ route('legal.contributor.articles.index') }}" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-5 py-3 text-sm font-bold hover:bg-slate-50">{{ __('legal.contributor.clear') }}</a>
        </div>
    </form>

    <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <ul class="divide-y divide-slate-100">
            @forelse ($articles as $article)
                <li class="flex flex-col gap-3 p-5 lg:flex-row lg:items-center lg:justify-between">
                    <div class="min-w-0">
                        <p class="break-words text-lg font-extrabold text-[#102f3a]">{{ $article->localized('title') }}</p>
                        <p class="mt-1 text-sm text-slate-600">
                            {{ $article->category?->localized('name') ?? '—' }}
                            &middot; {{ __('legal.status.'.$article->status) }}
                            &middot; {{ __('legal.contributor.updated', ['date' => $article->updated_at?->copy()->timezone('Asia/Dhaka')->format('d M Y')]) }}
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <a href="{{ route('legal.contributor.articles.preview', $article) }}" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-4 py-2 text-sm font-bold hover:bg-slate-50">{{ __('legal.editor.preview') }}</a>
                        <a href="{{ route('legal.contributor.articles.edit', $article) }}" class="inline-flex min-h-11 items-center rounded-xl border border-[#07655d] px-4 py-2 text-sm font-bold text-[#07655d] hover:bg-[#eff7f2]">{{ __('legal.contributor.edit') }}</a>
                    </div>
                </li>
            @empty
                <li class="p-8 text-center text-slate-600">{{ __('legal.contributor.empty') }}</li>
            @endforelse
        </ul>
    </section>
    {{ $articles->links() }}
</section>
@endsection
