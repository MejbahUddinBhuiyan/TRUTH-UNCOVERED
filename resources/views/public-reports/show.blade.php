
@extends('layouts.site')

@section('title', __('report_detail.page_title', [
    'title' => $report->title
]))

@section('content')

@php
    $categoryNames = trans('reports.category_names');
    $divisionNames = trans('reports.division_names');
@endphp

<!-- Report header -->
<section class="bg-gradient-to-br from-[#f1f8f4] to-[#e3f0e9] py-14">

    <div class="mx-auto max-w-5xl px-5">

        <a
            href="{{ route('public-reports.index') }}"
            class="inline-flex items-center gap-2
                   text-sm font-bold text-[#07655d]
                   hover:underline"
        >
            <span aria-hidden="true">&larr;</span>
            {{ __('report_detail.back_to_public_reports') }}
        </a>

        <div class="mt-8 flex flex-wrap items-center gap-3">

            <!-- Category -->
            <span class="rounded-full bg-white px-4 py-2
                         text-xs font-bold text-[#07655d]">
                {{ $categoryNames[$report->category]
                    ?? $report->category }}
            </span>

            <!-- Publication status -->
            <span class="rounded-full bg-[#dcefe5] px-4 py-2
                         text-xs font-bold text-[#07655d]">
                {{ __('report_detail.approved_for_publication') }}
            </span>

        </div>

        <!-- Original report title -->
        <h1 class="mt-6 text-3xl font-extrabold
                   leading-tight text-[#102f3a]
                   sm:text-5xl">
            {{ $report->title }}
        </h1>

        <p class="mt-5 text-sm text-slate-600">
            {{ __('report_detail.public_reference') }}:
            {{ $report->reference }}
        </p>

    </div>
</section>

<!-- Report content -->
<section class="mx-auto max-w-5xl px-5 py-12">

    <div class="grid items-start gap-7 lg:grid-cols-3">

        <!-- Incident summary -->
        <article class="rounded-3xl border border-slate-200
                        bg-white p-7 shadow-sm lg:col-span-2">

            <h2 class="text-2xl font-extrabold">
                {{ __('report_detail.incident_summary') }}
            </h2>

            <!-- Original approved summary, safely escaped -->
            <div class="mt-6 whitespace-pre-line break-words
                        leading-8 text-slate-700">{{ $report->summary }}</div>

            <!-- Publication notice -->
            <div class="mt-10 rounded-2xl border border-amber-200
                        bg-amber-50 p-5">

                <h3 class="font-bold text-amber-900">
                    {{ __('report_detail.important_information') }}
                </h3>

                <p class="mt-3 text-sm leading-7 text-amber-900">
                    {{ __('report_detail.privacy_notice') }}
                </p>

            </div>

            {{-- Citizen Report Flagging (Module 2, Feature 4) --}}
            @include('reports.partials.flag-report', ['report' => $report])

        </article>

        <!-- Report information -->
        <aside class="rounded-3xl border border-slate-200
                      bg-white p-7 shadow-sm">

            <h2 class="text-xl font-extrabold">
                {{ __('report_detail.report_information') }}
            </h2>

            <dl class="mt-7 space-y-6">

                <!-- Reference -->
                <div>
                    <dt class="text-sm text-slate-500">
                        {{ __('report_detail.reference') }}
                    </dt>

                    <dd class="mt-1 break-all font-bold">
                        {{ $report->reference }}
                    </dd>
                </div>

                <!-- Reporter (Member-3): server-side label only, never an identity -->
                @include('citizen.verification.partials._public-reporter', ['reference' => $report->reference])

                <!-- Category -->
                <div>
                    <dt class="text-sm text-slate-500">
                        {{ __('report_detail.category') }}
                    </dt>

                    <dd class="mt-1 font-semibold">
                        {{ $categoryNames[$report->category]
                            ?? $report->category }}
                    </dd>
                </div>

                <!-- Division -->
                <div>
                    <dt class="text-sm text-slate-500">
                        {{ __('report_detail.division') }}
                    </dt>

                    <dd class="mt-1 font-semibold">
                        {{ $divisionNames[$report->division]
                            ?? $report->division }}
                    </dd>
                </div>

                <!-- District -->
                <div>
                    <dt class="text-sm text-slate-500">
                        {{ __('report_detail.district') }}
                    </dt>

                    <dd class="mt-1 font-semibold">
                        @if ($report->district)
                            {{ $divisionNames[$report->district]
                                ?? $report->district }}
                        @else
                            {{ __('report_detail.not_specified') }}
                        @endif
                    </dd>
                </div>

                <!-- Institution -->
                @if ($report->institution_name)
                    <div>
                        <dt class="text-sm text-slate-500">
                            {{ __('report_detail.institution') }}
                        </dt>

                        <dd class="mt-1 break-words font-semibold">
                            {{ $report->institution_name }}
                        </dd>
                    </div>
                @endif

                <!-- Incident date -->
                <div>
                    <dt class="text-sm text-slate-500">
                        {{ __('report_detail.incident_date') }}
                    </dt>

                    <dd class="mt-1 font-semibold">
                        @if ($report->incident_date)
                            {{ $report->incident_date
                                ->locale(app()->getLocale())
                                ->translatedFormat('d F Y') }}
                        @else
                            {{ __('report_detail.not_specified') }}
                        @endif
                    </dd>
                </div>

                <!-- Publication date -->
                <div>
                    <dt class="text-sm text-slate-500">
                        {{ __('report_detail.published_date') }}
                    </dt>

                    <dd class="mt-1 font-semibold">
                        @if ($report->published_at)
                            {{ $report->published_at
                                ->locale(app()->getLocale())
                                ->translatedFormat('d F Y') }}
                        @else
                            {{ __('report_detail.not_available') }}
                        @endif
                    </dd>
                </div>

                <!-- Publication status -->
                <div>
                    <dt class="text-sm text-slate-500">
                        {{ __('report_detail.publication_status') }}
                    </dt>

                    <dd class="mt-1 font-bold text-[#07655d]">
                        {{ __('report_detail.approved_for_publication') }}
                    </dd>
                </div>

            </dl>

        </aside>

    </div>

    <!-- Return to directory -->
    <div class="mt-10">

        <a
            href="{{ route('public-reports.index') }}"
            class="inline-flex rounded-xl bg-[#07655d]
                   px-6 py-3 font-bold text-white
                   hover:bg-[#054f49]"
        >
            {{ __('report_detail.back_to_all_reports') }}
        </a>

    </div>

</section>

@endsection
