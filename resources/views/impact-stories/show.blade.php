@extends('layouts.site')

@php
    $title = $story->localized('title');
    $description = \Illuminate\Support\Str::limit((string) $story->localized('summary'), 200);
@endphp

@section('title', $title.' — '.__('impact.public.title'))
@section('meta_description', $description)

@push('meta')
    {{-- Metadata is rendered only for publicly visible stories. --}}
    <link rel="canonical" href="{{ $canonical }}">
    <meta property="og:type" content="article">
    <meta property="og:site_name" content="Truth Uncovered">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:locale" content="{{ app()->getLocale() === 'bn' ? 'bn_BD' : 'en_US' }}">
    <meta name="twitter:card" content="summary">
    <meta name="twitter:title" content="{{ $title }}">
    <meta name="twitter:description" content="{{ $description }}">
@endpush

@section('content')
<section class="bg-gradient-to-br from-[#f1f8f4] to-[#e3f0e9] py-12 sm:py-16">
    <div class="mx-auto max-w-4xl px-5">
        <a href="{{ route('impact-stories.index') }}" class="inline-flex min-h-11 items-center gap-2 font-bold text-[#07655d] hover:underline">&larr; {{ __('impact.public.back') }}</a>
        <p class="mt-6"><span class="rounded-full bg-white px-3 py-1 text-sm font-bold text-[#07655d]">{{ $story->categoryLabel() }}</span></p>
        <h1 class="mt-4 break-words text-3xl font-extrabold leading-tight text-[#102f3a] sm:text-5xl">{{ $title }}</h1>
        <p class="mt-4 text-slate-600">
            {{ __('impact.public.published_on', ['date' => $story->published_at?->copy()->timezone('Asia/Dhaka')->locale(app()->getLocale())->translatedFormat('d F Y')]) }}
            @if ($story->localized('location')) · {{ $story->localized('location') }}@endif
            @if ($story->outcome_date) · {{ __('impact.public.outcome_date', ['date' => $story->outcome_date->locale(app()->getLocale())->translatedFormat('d F Y')]) }}@endif
        </p>
        <p class="mt-6 max-w-prose text-xl leading-9 text-slate-700">{{ $story->localized('summary') }}</p>
        <div class="mt-6">@include('impact-stories._share', ['story' => $story])</div>
    </div>
</section>

<div class="mx-auto max-w-4xl space-y-12 px-5 py-12">
    @include('impact-stories._story_body', ['story' => $story])

    @if ($publicSummary)
        <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-xl font-extrabold text-[#102f3a]">{{ __('impact.public.related_public') }}</h2>
            <p class="mt-2 leading-7 text-slate-600">{{ __('impact.public.related_public_help') }}</p>
            <a href="{{ route('public-reports.show', $publicSummary->reference) }}" class="mt-4 inline-flex min-h-11 items-center rounded-xl border border-[#07655d] px-5 py-2 font-bold text-[#07655d] hover:bg-[#eff7f2]">{{ __('impact.public.open_public_summary') }}</a>
        </section>
    @endif

    <aside class="rounded-3xl border border-amber-200 bg-[#fffbeb] p-6 leading-7 text-[#92400e]">
        <h2 class="font-extrabold">{{ __('impact.public.privacy_heading') }}</h2>
        <p class="mt-2">{{ __('impact.public.privacy') }}</p>
    </aside>

    @if ($related->isNotEmpty())
        <section aria-labelledby="related-heading">
            <h2 id="related-heading" class="text-2xl font-extrabold text-[#102f3a]">{{ __('impact.public.related') }}</h2>
            <div class="mt-6 grid gap-6 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($related as $relatedStory)
                    @include('impact-stories._card', ['story' => $relatedStory])
                @endforeach
            </div>
        </section>
    @endif
</div>
@endsection
