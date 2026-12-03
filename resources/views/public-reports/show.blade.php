
@extends('layouts.site')

@section('title', $report->title . ' | Truth Uncovered')

@section('content')

<section class="bg-gradient-to-br from-[#f1f8f4] to-[#e3f0e9] py-14">
    <div class="mx-auto max-w-5xl px-5">

        <a
            href="{{ route('public-reports.index') }}"
            class="inline-flex items-center gap-2 text-sm
                   font-bold text-[#07655d] hover:underline"
        >
            &larr; Back to Public Reports
        </a>

        <div class="mt-8 flex flex-wrap items-center gap-3">
            <span class="rounded-full bg-white px-4 py-2
                         text-xs font-bold text-[#07655d]">
                {{ $report->category }}
            </span>

            <span class="rounded-full bg-[#dcefe5] px-4 py-2
                         text-xs font-bold text-[#07655d]">
                Approved for publication
            </span>
        </div>

        <h1 class="mt-6 text-3xl font-extrabold
                   leading-tight text-[#102f3a]
                   sm:text-5xl">
            {{ $report->title }}
        </h1>

        <p class="mt-5 text-sm text-slate-600">
            Public reference: {{ $report->reference }}
        </p>
    </div>
</section>

<section class="mx-auto max-w-5xl px-5 py-12">

    <div class="grid gap-7 lg:grid-cols-3">

        <!-- Main report content -->
        <article class="rounded-3xl border border-slate-200
                        bg-white p-7 shadow-sm lg:col-span-2">

            <h2 class="text-2xl font-extrabold">
                Incident Summary
            </h2>

            <div class="mt-6 whitespace-pre-line break-words
                        leading-8 text-slate-700">{{ $report->summary }}</div>

            <div class="mt-10 rounded-2xl border border-amber-200
                        bg-amber-50 p-5">

                <h3 class="font-bold text-amber-900">
                    Important information
                </h3>

                <p class="mt-3 text-sm leading-7 text-amber-900">
                    Publication approval does not independently
                    establish an allegation as fact.
                    Public summaries must not reveal private
                    reporter identities or confidential evidence.
                </p>
            </div>
        </article>

        <!-- Public case metadata -->
        <aside class="rounded-3xl border border-slate-200
                      bg-white p-7 shadow-sm">

            <h2 class="text-xl font-extrabold">
                Report Information
            </h2>

            <dl class="mt-7 space-y-6">

                <div>
                    <dt class="text-sm text-slate-500">
                        Reference
                    </dt>
                    <dd class="mt-1 font-bold break-all">
                        {{ $report->reference }}
                    </dd>
                </div>

                <div>
                    <dt class="text-sm text-slate-500">
                        Category
                    </dt>
                    <dd class="mt-1 font-semibold">
                        {{ $report->category }}
                    </dd>
                </div>

                <div>
                    <dt class="text-sm text-slate-500">
                        Division
                    </dt>
                    <dd class="mt-1 font-semibold">
                        {{ $report->division }}
                    </dd>
                </div>

                <div>
                    <dt class="text-sm text-slate-500">
                        District
                    </dt>
                    <dd class="mt-1 font-semibold">
                        {{ $report->district ?? 'Not specified' }}
                    </dd>
                </div>

                @if ($report->institution_name)
                    <div>
                        <dt class="text-sm text-slate-500">
                            Institution
                        </dt>
                        <dd class="mt-1 font-semibold break-words">
                            {{ $report->institution_name }}
                        </dd>
                    </div>
                @endif

                <div>
                    <dt class="text-sm text-slate-500">
                        Incident Date
                    </dt>
                    <dd class="mt-1 font-semibold">
                        {{ $report->incident_date
                            ?->format('d M Y') ?? 'Not specified' }}
                    </dd>
                </div>

                <div>
                    <dt class="text-sm text-slate-500">
                        Published Date
                    </dt>
                    <dd class="mt-1 font-semibold">
                        {{ $report->published_at
                            ?->format('d M Y') ?? 'Not available' }}
                    </dd>
                </div>

                <div>
                    <dt class="text-sm text-slate-500">
                        Publication Status
                    </dt>
                    <dd class="mt-1 font-bold text-[#07655d]">
                        Approved for publication
                    </dd>
                </div>

            </dl>
        </aside>
    </div>

    <div class="mt-10">
        <a
            href="{{ route('public-reports.index') }}"
            class="inline-flex rounded-xl bg-[#07655d]
                   px-6 py-3 font-bold text-white
                   hover:bg-[#054f49]"
        >
            Back to All Reports
        </a>
    </div>
</section>

@endsection
