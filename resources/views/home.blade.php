
@extends('layouts.site')

@section('title', __('home.page_title'))

@section('content')

<!-- Hero section -->
<section class="relative overflow-hidden bg-gradient-to-br
                from-[#f7faf7] via-[#f1f8f4] to-[#e2f0e9]">

    <div class="mx-auto grid max-w-7xl items-center gap-12
                px-5 py-20 lg:grid-cols-2 lg:py-28">

        <!-- Hero text -->
        <div>
            <span class="inline-block rounded-full bg-white
                         px-4 py-2 text-xs font-bold
                         text-[#96602b] shadow-sm">
                {{ __('home.community_badge') }}
            </span>

            <h1 class="mt-8 text-4xl font-extrabold
                       leading-[1.13] tracking-tight
                       text-[#102f3a] sm:text-5xl xl:text-6xl">

                {{ __('home.hero_title_one') }}

                <span class="mt-2 block text-[#07655d]">
                    {{ __('home.hero_title_two') }}
                </span>
            </h1>

            <p class="mt-7 max-w-xl text-lg leading-8
                      text-slate-600">
                {{ __('home.hero_description') }}
            </p>

            <div class="mt-9 flex flex-wrap gap-3">

                <a href="#how-it-works"
                   class="rounded-xl bg-[#07655d] px-6 py-4
                          font-bold text-white hover:bg-[#054f49]">
                    {{ __('home.learn_to_report') }}
                </a>

                <a href="{{ route('public-reports.index') }}"
                   class="rounded-xl border border-slate-200
                          bg-white px-6 py-4 font-bold
                          text-[#102f3a] hover:border-[#07655d]">
                    {{ __('home.explore_public') }}
                </a>

            </div>

            <p class="mt-5 text-sm text-slate-500">
                {{ __('home.hero_notice') }}
            </p>
        </div>

        <!-- Regional overview -->
        <div class="rounded-3xl border border-[#dce8e1]
                    bg-white p-7 shadow-xl shadow-[#123f36]/10">

            <div class="flex flex-wrap items-center
                        justify-between gap-3">

                <h2 class="flex items-center gap-2
                           font-bold text-[#102f3a]">

                    <x-bd-flag class="h-5 w-8"/>

                    <span>
                        {{ __('home.regional_heading') }}
                    </span>

                </h2>

                <span class="rounded-full bg-[#eff7f2]
                             px-3 py-1 text-xs font-bold
                             text-[#07655d]">
                    {{ __('home.preview_label') }}
                </span>

            </div>

            <div class="mt-8 rounded-2xl bg-[#f3f8f5] p-6">

                <div class="grid grid-cols-2 gap-4">

                    <div class="rounded-xl bg-white p-5">

                        <p class="text-3xl font-extrabold
                                  text-[#07655d]">
                            {{ __('home.divisions_count') }}
                        </p>

                        <p class="mt-2 text-sm font-semibold">
                            {{ __('home.divisions') }}
                        </p>

                        <p class="mt-1 text-xs text-slate-500">
                            {{ __('home.bangladesh_overview') }}
                        </p>

                    </div>

                    <div class="rounded-xl bg-white p-5">

                        <p class="text-3xl font-extrabold
                                  text-[#07655d]">
                            {{ __('home.samples_count') }}
                        </p>

                        <p class="mt-2 text-sm font-semibold">
                            {{ __('home.sample_summaries') }}
                        </p>

                        <p class="mt-1 text-xs text-slate-500">
                            {{ __('home.fictional_examples') }}
                        </p>

                    </div>

                </div>

                <div class="mt-5 space-y-3">

                    <div class="rounded-xl border
                                border-[#deebe3] bg-white p-4">

                        <p class="font-bold">
                            {{ __('home.review_heading') }}
                        </p>

                        <p class="mt-1 text-sm text-slate-500">
                            {{ __('home.review_description') }}
                        </p>

                    </div>

                    <div class="rounded-xl border
                                border-[#deebe3] bg-white p-4">

                        <p class="font-bold">
                            {{ __('home.patterns_heading') }}
                        </p>

                        <p class="mt-1 text-sm text-slate-500">
                            {{ __('home.patterns_description') }}
                        </p>

                    </div>

                </div>
            </div>

            <p class="mt-4 text-xs text-slate-500">
                {{ __('home.regional_notice') }}
            </p>

        </div>
    </div>
</section>

<!-- Privacy and benefits -->
<section id="privacy" class="mx-auto max-w-7xl px-5 py-16">

    <div class="grid gap-5 md:grid-cols-3">

        <article class="rounded-2xl border border-slate-200
                        bg-white p-7 shadow-sm">

            <div class="mb-5 text-3xl" aria-hidden="true">
                🔒
            </div>

            <h2 class="text-lg font-bold">
                {{ __('home.privacy_heading') }}
            </h2>

            <p class="mt-3 leading-7 text-slate-600">
                {{ __('home.privacy_description') }}
            </p>

        </article>

        <article class="rounded-2xl border border-slate-200
                        bg-white p-7 shadow-sm">

            <div class="mb-5 text-3xl" aria-hidden="true">
                ◷
            </div>

            <h2 class="text-lg font-bold">
                {{ __('home.status_heading') }}
            </h2>

            <p class="mt-3 leading-7 text-slate-600">
                {{ __('home.status_description') }}
            </p>

        </article>

        <article class="rounded-2xl border border-slate-200
                        bg-white p-7 shadow-sm">

            <div class="mb-5 text-3xl" aria-hidden="true">
                ▥
            </div>

            <h2 class="text-lg font-bold">
                {{ __('home.information_heading') }}
            </h2>

            <p class="mt-3 leading-7 text-slate-600">
                {{ __('home.information_description') }}
            </p>

        </article>

    </div>
</section>

<!-- How it works -->
<section id="how-it-works" class="bg-white py-20">

    <div class="mx-auto max-w-7xl px-5">

        <p class="text-xs font-bold uppercase tracking-[0.2em]
                  text-[#07655d]">
            {{ __('home.how_eyebrow') }}
        </p>

        <h2 class="mt-4 text-3xl font-extrabold
                   text-[#102f3a] sm:text-4xl">
            {{ __('home.how_heading') }}
        </h2>

        <div class="mt-10 grid gap-5 md:grid-cols-3">

            @foreach ([
                [
                    '01',
                    __('home.step_one_title'),
                    __('home.step_one_description'),
                ],
                [
                    '02',
                    __('home.step_two_title'),
                    __('home.step_two_description'),
                ],
                [
                    '03',
                    __('home.step_three_title'),
                    __('home.step_three_description'),
                ],
            ] as [$number, $heading, $description])

                <div class="rounded-2xl border border-slate-200
                            bg-[#f8fbf9] p-7">

                    <span class="text-3xl font-extrabold
                                 text-[#07655d]">
                        {{ $number }}
                    </span>

                    <h3 class="mt-5 text-xl font-bold">
                        {{ $heading }}
                    </h3>

                    <p class="mt-3 leading-7 text-slate-600">
                        {{ $description }}
                    </p>

                </div>

            @endforeach

        </div>
    </div>
</section>

<!-- Public directory preview -->
<section id="public-directory"
         class="mx-auto max-w-7xl px-5 py-20">

    <div class="rounded-3xl bg-[#0d3940]
                px-8 py-14 text-white md:px-14">

        <p class="text-xs font-bold uppercase
                  tracking-[0.2em] text-[#a1e3d6]">
            {{ __('home.directory_eyebrow') }}
        </p>

        <h2 class="mt-5 max-w-2xl text-3xl
                   font-extrabold sm:text-4xl">
            {{ __('home.directory_heading') }}
        </h2>

        <p class="mt-5 max-w-2xl leading-8
                  text-slate-200">
            {{ __('home.directory_description') }}
        </p>

        <a href="{{ route('public-reports.index') }}"
           class="mt-8 inline-flex rounded-xl
                  bg-white px-6 py-3 font-bold
                  text-[#07655d] hover:bg-slate-100">

            {{ __('home.browse_reports') }}

            <span class="ml-2" aria-hidden="true">
                &rarr;
            </span>

        </a>

    </div>
</section>

@endsection
