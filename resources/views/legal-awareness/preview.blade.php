@extends('layouts.site')

@section('title', __('legal.editor.preview_title').' — Truth Uncovered')

@push('meta')
    <meta name="robots" content="noindex,nofollow">
@endpush

@section('content')
<section class="mx-auto max-w-4xl space-y-6 px-5 py-10">
    <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm font-semibold text-amber-950">{{ __('legal.editor.preview_notice') }}</div>
    <a href="{{ route('legal.contributor.articles.edit', $article) }}" class="inline-block text-sm font-bold text-[#07655d] hover:underline">&larr; {{ __('legal.contributor.edit') }}</a>
    <header class="rounded-3xl border border-[#dce8e1] bg-white p-6 shadow-sm sm:p-10">
        <p class="text-sm font-bold uppercase tracking-wide text-[#07655d]">{{ $article->category?->localized('name') }}</p>
        <h1 class="mt-4 break-words text-3xl font-extrabold leading-tight text-[#102f3a] sm:text-4xl">{{ $article->localized('title') }}</h1>
        @if ($article->localized('excerpt'))<p class="mt-4 text-lg leading-8 text-slate-600">{{ $article->localized('excerpt') }}</p>@endif
        @if ($article->topics->isNotEmpty())
            <div class="mt-5 flex flex-wrap gap-2">
                @foreach ($article->topics as $topic)<span class="rounded-full bg-[#eff7f2] px-3 py-1 text-sm font-semibold text-[#075e56]">{{ $topic->localized('name') }}</span>@endforeach
            </div>
        @endif
    </header>
    @include('legal-awareness._article-body')
    @if ($sources !== [])
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-xl font-extrabold">{{ __('legal.public.sources') }}</h2>
            <ul class="mt-3 list-disc space-y-2 pl-5">
                @foreach ($sources as $source)
                    <li><a href="{{ $source['url'] }}" target="_blank" rel="noopener noreferrer" class="break-all font-semibold text-[#07655d] underline">{{ $source['label'] }}</a></li>
                @endforeach
            </ul>
        </section>
    @endif
</section>
@endsection
