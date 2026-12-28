@extends('layouts.site')
@use('App\Enums\CaseStage')
@use('App\Enums\ReportStatus')
@use('App\Support\TrustDisplay')

@section('title', __('report_making.page_title_show', [
    'title' => $report->title ?: __('report_making.details.draft_badge'),
]))

@section('content')
@php
    $canTrackCase = auth()->user()->can('viewCase', $report)
        && $report->submitted_at && filled($report->reference);
    $isCaseClosed = in_array($report->status, [ReportStatus::Closed, ReportStatus::Rejected], true)
        || $report->effectiveCaseStage() === CaseStage::Closed;
@endphp
<div data-case-report-page data-case-login-url="{{ route('login') }}">

<section class="bg-gradient-to-br from-[#f1f8f4] to-[#e3f0e9] py-14">
    <div class="mx-auto max-w-6xl px-5">
        <a
            href="{{ route('reports.index') }}"
            class="inline-flex items-center gap-2 text-sm font-bold text-[#07655d] hover:underline"
        >
            &larr; {{ __('report_making.actions.back_to_my_reports') }}
        </a>

        <div class="mt-6 flex flex-wrap items-center gap-3">
            @include('reports.partials._status-badge', ['status' => $report->status])

            @if ($report->category)
                <span class="rounded-full bg-white px-4 py-1.5 text-xs font-bold text-[#07655d]">
                    {{ $report->category->label() }}
                </span>
            @endif
        </div>

        <h1 class="mt-5 text-3xl font-extrabold leading-tight text-[#102f3a] sm:text-5xl">
            {{ $report->title ?: __('report_making.details.draft_badge') }}
        </h1>

        <p class="mt-4 text-sm text-slate-600">
            {{ __('report_making.details.reference_code') }}:
            <span class="font-mono font-bold text-[#102f3a]">
                {{ $report->reference ?? __('report_making.list.not_submitted_ref') }}
            </span>
        </p>
        @if ($canTrackCase)
            <a href="{{ route('reports.case', $report) }}" class="mt-6 inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-[#07655d] px-5 py-3 text-base font-bold text-white hover:bg-[#054f49]" data-track-case>
                @include('cases._icon', ['icon' => 'case_stage_changed'])
                {{ __('cases.ui.track_case') }}
            </a>
        @endif
    </div>
</section>

<section class="mx-auto max-w-6xl space-y-8 px-5 py-10">
    @if (session('status'))
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-900" role="status">
            {{ session('status') }}
        </div>
    @endif

    @if (session('error'))
        <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-semibold text-rose-900" role="alert">
            {{ session('error') }}
        </div>
    @endif

    <div class="grid items-start gap-8 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            {{-- Narrative --}}
            <article class="rounded-3xl border border-slate-200 bg-white p-7 shadow-sm">
                <h2 class="text-xl font-extrabold text-[#102f3a]">
                    {{ __('report_making.details.summary_heading') }}
                </h2>

                <div class="mt-5 whitespace-pre-line break-words leading-7 text-slate-700">
                    {{ $report->description ?: __('report_making.details.not_specified') }}
                </div>

                <div class="mt-8 rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm leading-6 text-amber-950">
                    <p class="font-bold">{{ __('report_making.details.privacy_heading') }}</p>
                    <p class="mt-2">{{ __('report_making.details.private_notice') }}</p>
                    @if (! $report->isEditable())
                        <p class="mt-2 font-medium">{{ __('report_making.details.locked_notice') }}</p>
                    @endif
                    @if ($canTrackCase)
                        <p class="mt-2">{{ __($isCaseClosed ? 'report_making.details.track_case_history' : 'report_making.details.track_case_notice') }}</p>
                    @endif
                </div>
            </article>

            {{-- Status timeline --}}
            <section class="rounded-3xl border border-slate-200 bg-white p-7 shadow-sm">
                <h2 class="text-xl font-extrabold text-[#102f3a]">
                    {{ __('report_making.details.timeline_heading') }}
                </h2>

                @if ($report->statusHistories->isEmpty())
                    <p class="mt-4 text-sm text-slate-500">
                        {{ __('report_making.details.no_timeline') }}
                    </p>
                @else
                    <ol class="mt-6 space-y-5 border-l-2 border-[#cce3d8] pl-5">
                        @foreach ($report->statusHistories as $entry)
                            <li class="relative">
                                <span class="absolute -left-[27px] top-1 h-3 w-3 rounded-full bg-[#07655d] ring-4 ring-white"></span>
                                <div class="flex flex-wrap items-center gap-2">
                                    @include('reports.partials._status-badge', ['status' => $entry->to_status])
                                    <span class="text-xs text-slate-500">
                                        {{ $entry->created_at->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}
                                    </span>
                                </div>
                                @if ($entry->note)
                                    <p class="mt-2 text-sm text-slate-600">{{ $entry->note }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        </div>

        {{-- Metadata sidebar --}}
        <aside class="space-y-6">
            <div class="rounded-3xl border border-slate-200 bg-white p-7 shadow-sm">
                <h2 class="text-lg font-extrabold text-[#102f3a]">
                    {{ __('report_making.details.metadata_heading') }}
                </h2>

                <dl class="mt-5 space-y-4 text-sm">
                    <div>
                        <dt class="text-xs text-slate-500">{{ __('report_making.fields.category') }}</dt>
                        <dd class="mt-0.5 font-bold text-[#102f3a]">
                            {{ $report->category ? $report->category->label() : __('report_making.details.not_specified') }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs text-slate-500">{{ __('report_making.fields.division') }}</dt>
                        <dd class="mt-0.5 font-semibold">
                            {{ $report->division ? TrustDisplay::division($report->division) : __('report_making.details.not_specified') }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs text-slate-500">{{ __('report_making.fields.district') }}</dt>
                        <dd class="mt-0.5 font-semibold">
                            {{ $report->district ? TrustDisplay::district($report->district) : __('report_making.details.not_specified') }}
                        </dd>
                    </div>

                    @if ($report->upazila_or_location)
                        <div>
                            <dt class="text-xs text-slate-500">{{ __('report_making.fields.upazila_or_location') }}</dt>
                            <dd class="mt-0.5 font-semibold break-words">{{ $report->upazila_or_location }}</dd>
                        </div>
                    @endif

                    @if ($report->latitude !== null && $report->longitude !== null)
                        <div>
                            <dt class="text-xs text-slate-500">{{ __('report_making.fields.map_coordinates_label') }}</dt>
                            <dd class="mt-0.5 font-mono text-xs font-semibold">
                                {{ number_format((float) $report->latitude, 6, '.', '') }}, {{ number_format((float) $report->longitude, 6, '.', '') }}
                            </dd>
                        </div>
                    @endif

                    <div>
                        <dt class="text-xs text-slate-500">{{ __('report_making.fields.institution_name') }}</dt>
                        <dd class="mt-0.5 font-semibold break-words">
                            {{ $report->institution?->name ?? $report->institution_name ?? __('report_making.details.not_specified') }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs text-slate-500">{{ __('report_making.fields.incident_date') }}</dt>
                        <dd class="mt-0.5 font-semibold">
                            @if ($report->incident_date)
                                {{ $report->incident_date->locale(app()->getLocale())->translatedFormat('d F Y') }}
                                @if ($report->incident_time)
                                    &middot; {{ $report->incident_time }}
                                @endif
                            @else
                                {{ __('report_making.details.not_specified') }}
                            @endif
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs text-slate-500">{{ __('report_making.fields.identity_preference') }}</dt>
                        <dd class="mt-0.5 font-semibold">
                            {{ $report->identity_preference?->label() ?? __('report_making.details.not_specified') }}
                        </dd>
                    </div>

                    @if ($report->submitted_at)
                        <div>
                            <dt class="text-xs text-slate-500">{{ __('report_making.confirmation.submitted_at_label') }}</dt>
                            <dd class="mt-0.5 font-semibold">
                                {{ $report->submitted_at->locale(app()->getLocale())->translatedFormat('d F Y, H:i') }}
                            </dd>
                        </div>
                    @endif
                </dl>

            </div>

            {{-- Encrypted Evidence Vault (Member-2) --}}
            @include('evidence.partials._report-panel', ['report' => $report])

            @if ($report->isEditable())
                <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm space-y-3">
                    <a
                        href="{{ route('reports.edit', $report) }}"
                        class="block w-full rounded-xl bg-[#07655d] px-5 py-3 text-center text-sm font-bold text-white hover:bg-[#054f49]"
                    >
                        {{ __('report_making.actions.edit_draft') }}
                    </a>

                    <form method="POST" action="{{ route('reports.submit', $report) }}">
                        @csrf
                        <button
                            type="submit"
                            class="w-full rounded-xl border border-[#07655d] bg-[#eff7f2] px-5 py-3 text-sm font-bold text-[#07655d] hover:bg-[#e0efe8]"
                        >
                            {{ __('report_making.actions.submit_report') }}
                        </button>
                    </form>

                    <form
                        method="POST"
                        action="{{ route('reports.destroy', $report) }}"
                        onsubmit="return confirm('{{ __('report_making.actions.delete_confirm') }}')"
                    >
                        @csrf
                        @method('DELETE')
                        <button
                            type="submit"
                            class="w-full rounded-xl border border-rose-200 bg-rose-50 px-5 py-2.5 text-xs font-bold text-rose-700 hover:bg-rose-100"
                        >
                            {{ __('report_making.actions.delete_draft') }}
                        </button>
                    </form>
                </div>
            @endif
        </aside>
    </div>
</section>

</div>
@endsection
