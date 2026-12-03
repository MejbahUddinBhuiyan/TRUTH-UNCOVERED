
@extends('layouts.site')

@section('title', 'Home | Truth Uncovered')

@section('content')

<!-- Hero section -->
<section class="relative overflow-hidden bg-gradient-to-br
                from-[#f7faf7] via-[#f1f8f4] to-[#e2f0e9]">

    <div class="mx-auto grid max-w-7xl items-center gap-12
                px-5 py-20 lg:grid-cols-2 lg:py-28">

        <!-- Hero text -->
        <div>
            <span class="inline-block rounded-full bg-white
                         px-4 py-2 text-xs font-bold text-[#96602b]
                         shadow-sm">
                Built for communities across Bangladesh
            </span>

            <h1 class="mt-8 text-4xl font-extrabold
                       leading-[1.13] tracking-tight
                       text-[#102f3a] sm:text-5xl xl:text-6xl">
                Your voice matters.
                <span class="mt-2 block text-[#07655d]">
                    Your safety comes first.
                </span>
            </h1>

            <p class="mt-7 max-w-xl text-lg leading-8
                      text-slate-600">
                A private starting point to document an incident,
                follow its review, and understand community-level
                patterns — without turning unverified claims
                into public accusations.
            </p>

            <div class="mt-9 flex flex-wrap gap-3">
                <a href="#how-it-works"
                   class="rounded-xl bg-[#07655d] px-6 py-4
                          font-bold text-white hover:bg-[#054f49]">
                    Learn how to report
                </a>

                <a href="{{ route('public-reports.index') }}"
                   class="rounded-xl border border-slate-200
                          bg-white px-6 py-4 font-bold
                          text-[#102f3a] hover:border-[#07655d]">
                    Explore public information
                </a>
            </div>

            <p class="mt-5 text-sm text-slate-500">
                Privacy first. Real report submission is not yet
                enabled in this development build.
            </p>
        </div>

        <!-- Regional overview -->
        <div class="rounded-3xl border border-[#dce8e1]
                    bg-white p-7 shadow-xl shadow-[#123f36]/10">

            <div class="flex items-center justify-between gap-3">
                
<h2 class="flex items-center gap-2
           font-bold text-[#102f3a]">

    <x-bd-flag class="h-5 w-8"/>

    <span>
        Bangladesh · Regional overview
    </span>

</h2>


                <span class="rounded-full bg-[#eff7f2] px-3 py-1
                             text-xs font-bold text-[#07655d]">
                    DEMO VIEW
                </span>
            </div>

            <div class="mt-8 rounded-2xl bg-[#f3f8f5] p-6">

                <div class="grid grid-cols-2 gap-4">
                    <div class="rounded-xl bg-white p-5">
                        <p class="text-3xl font-extrabold
                                  text-[#07655d]">
                            8
                        </p>
                        <p class="mt-2 text-sm font-semibold">
                            Divisions
                        </p>
                        <p class="mt-1 text-xs text-slate-500">
                            Bangladesh overview
                        </p>
                    </div>

                    <div class="rounded-xl bg-white p-5">
                        <p class="text-3xl font-extrabold
                                  text-[#07655d]">
                            3
                        </p>
                        <p class="mt-2 text-sm font-semibold">
                            Demo summaries
                        </p>
                        <p class="mt-1 text-xs text-slate-500">
                            Fictional test records
                        </p>
                    </div>
                </div>

                <div class="mt-5 space-y-3">
                    <div class="rounded-xl border border-[#deebe3]
                                bg-white p-4">
                        <p class="font-bold">
                            Review before publication
                        </p>
                        <p class="mt-1 text-sm text-slate-500">
                            Pending reports remain private.
                        </p>
                    </div>

                    <div class="rounded-xl border border-[#deebe3]
                                bg-white p-4">
                        <p class="font-bold">
                            Patterns, not accusations
                        </p>
                        <p class="mt-1 text-sm text-slate-500">
                            Public summaries require approval.
                        </p>
                    </div>
                </div>
            </div>

            <p class="mt-4 text-xs text-slate-500">
                This panel displays illustrative information,
                not live incident statistics.
            </p>
        </div>
    </div>
</section>

<!-- Key benefits -->
<section id="privacy" class="mx-auto max-w-7xl px-5 py-16">
    <div class="grid gap-5 md:grid-cols-3">

        <article class="rounded-2xl border border-slate-200
                        bg-white p-7 shadow-sm">
            <div class="mb-5 text-3xl">🔒</div>
            <h2 class="text-lg font-bold">
                Privacy from the start
            </h2>
            <p class="mt-3 leading-7 text-slate-600">
                Reporters' private information and evidence
                must not appear in the public directory.
            </p>
        </article>

        <article class="rounded-2xl border border-slate-200
                        bg-white p-7 shadow-sm">
            <div class="mb-5 text-3xl">◷</div>
            <h2 class="text-lg font-bold">
                Clear review status
            </h2>
            <p class="mt-3 leading-7 text-slate-600">
                The planned reporting workflow will help
                citizens follow cases through review stages.
            </p>
        </article>

        <article class="rounded-2xl border border-slate-200
                        bg-white p-7 shadow-sm">
            <div class="mb-5 text-3xl">▥</div>
            <h2 class="text-lg font-bold">
                Useful public information
            </h2>
            <p class="mt-3 leading-7 text-slate-600">
                Explore approved summaries while protecting
                sensitive reporting details.
            </p>
        </article>

    </div>
</section>

<!-- How it works -->
<section id="how-it-works" class="bg-white py-20">
    <div class="mx-auto max-w-7xl px-5">

        <p class="text-xs font-bold uppercase tracking-[0.2em]
                  text-[#07655d]">
            How Truth Uncovered works
        </p>

        <h2 class="mt-4 text-3xl font-extrabold
                   text-[#102f3a] sm:text-4xl">
            Three steps. A clearer path forward.
        </h2>

        <div class="mt-10 grid gap-5 md:grid-cols-3">

            @foreach ([
                [
                    '01',
                    'Document',
                    'Prepare an incident report and provide relevant details.'
                ],
                [
                    '02',
                    'Review',
                    'Authorized reviewers assess submissions before publication.'
                ],
                [
                    '03',
                    'Understand',
                    'Explore approved, privacy-safe summaries of reported issues.'
                ]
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

    <div class="rounded-3xl bg-[#0d3940] px-8 py-14
                text-white md:px-14">

        <p class="text-xs font-bold uppercase tracking-[0.2em]
                  text-[#a1e3d6]">
            Public Verified Report Directory
        </p>

        <h2 class="mt-5 max-w-2xl text-3xl font-extrabold
                   sm:text-4xl">
            Understand community concerns responsibly.
        </h2>

        <p class="mt-5 max-w-2xl leading-8 text-slate-200">
            The directory will let visitors search and filter
            approved public incident summaries by location,
            category, and keywords.
        </p>

        <div class="mt-8 inline-flex rounded-xl border
                    border-white/20 bg-white/10 px-5 py-3
                    text-sm font-semibold">
            Full directory interface coming in the next milestone
        </div>
    </div>
</section>

@endsection
