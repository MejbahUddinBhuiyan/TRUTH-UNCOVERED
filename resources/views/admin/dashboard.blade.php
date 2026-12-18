@extends('layouts.admin')

@section('title', __('admin.dashboard.title').' — Truth Uncovered')

@section('content')
@php
    $cards = [
        ['total_reports', null], ['pending', 'submitted'], ['under_review', 'under_review'],
        ['needs_info', 'needs_info'], ['verified', 'verified'], ['action_taken', 'action_taken'],
        ['closed', 'closed'], ['rejected', 'rejected'],
    ];
@endphp
<div class="space-y-8">
    <header class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-sm font-bold text-[#07655d]">{{ __('admin.dashboard.welcome') }}, {{ auth()->user()->name }}</p>
            <h1 class="mt-2 text-3xl font-extrabold tracking-tight sm:text-4xl">{{ __('admin.dashboard.title') }}</h1>
            <p class="mt-2 max-w-2xl text-sm text-slate-600">{{ __('admin.dashboard.subtitle') }}</p>
        </div>
        <p class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600">{{ now()->locale(app()->getLocale())->translatedFormat('d F Y') }}</p>
    </header>

    <section aria-labelledby="statistics-heading">
        <h2 id="statistics-heading" class="mb-4 text-xl font-extrabold">{{ __('admin.dashboard.statistics') }}</h2>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($cards as [$key, $status])
                <a href="{{ route('admin.reports.index', $status ? ['status' => $status] : []) }}" class="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm hover:border-[#07655d]">
                    <p class="min-h-10 text-sm font-medium leading-5 text-slate-600">{{ __('admin.dashboard.stats.'.$key) }}</p>
                    <p class="mt-3 text-3xl font-extrabold text-[#07655d]">{{ number_format($stats[$key]) }}</p>
                </a>
            @endforeach
        </div>
    </section>

    {{-- Multi-Admin Verification workflow cards --}}
    @include('admin.partials._dashboard_workflow')

    <section class="grid gap-4 sm:grid-cols-2" aria-label="{{ __('admin.dashboard.workloads') }}">
        <a href="{{ route('admin.evidence.index') }}" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm hover:border-[#07655d]">
            <h2 class="font-bold">{{ __('admin.dashboard.stats.evidence_reports') }}</h2>
            <p class="mt-3 text-3xl font-extrabold text-[#07655d]">{{ number_format($stats['evidence_reports']) }}</p>
            <p class="mt-2 text-sm leading-6 text-slate-500">{{ __('admin.dashboard.evidence_help') }}</p>
        </a>
        <a href="{{ route('admin.publication.index', ['state' => 'awaiting']) }}" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm hover:border-[#07655d]">
            <h2 class="font-bold">{{ __('admin.dashboard.stats.publication_pending') }}</h2>
            <p class="mt-3 text-3xl font-extrabold text-[#07655d]">{{ number_format($stats['publication_pending']) }}</p>
            <p class="mt-2 text-sm leading-6 text-slate-500">{{ __('admin.dashboard.publication_help') }}</p>
        </a>
    </section>

    <div class="grid items-start gap-6 xl:grid-cols-2">
        <section class="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3"><h2 class="text-xl font-extrabold">{{ __('admin.dashboard.decisions') }}</h2><a href="{{ route('admin.audit.index') }}" class="text-sm font-bold text-[#07655d] hover:underline">{{ __('admin.dashboard.all_activity') }}</a></div>
            <div class="mt-5 divide-y divide-slate-100">
                @forelse ($recentDecisions as $decision)
                    <article class="py-4 first:pt-0">
                        <h3 class="text-sm font-bold">{{ __('admin.audit.actions.'.$decision->action) }}</h3>
                        <a href="{{ route('admin.reports.show', $decision->report_uuid) }}" class="mt-2 inline-block break-all text-sm font-semibold text-[#07655d] hover:underline">{{ $decision->subject_identifier }}</a>
                        <p class="mt-2 text-xs text-slate-500">{{ $decision->actor_name ?: __('admin.audit.system') }} · {{ $decision->occurred_at->format('d M Y, H:i') }} UTC</p>
                    </article>
                @empty
                    <p class="text-sm text-slate-500">{{ __('admin.dashboard.no_decisions') }}</p>
                @endforelse
            </div>
        </section>
        <section class="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3"><h2 class="text-xl font-extrabold">{{ __('admin.dashboard.updated') }}</h2><a href="{{ route('admin.reports.index', ['sort' => 'updated']) }}" class="text-sm font-bold text-[#07655d] hover:underline">{{ __('admin.dashboard.all_reports') }}</a></div>
            <div class="mt-5 divide-y divide-slate-100">
                @forelse ($recentUpdatedReports as $report)
                    <article class="py-4 first:pt-0">
                        <a href="{{ route('admin.reports.show', $report) }}" class="break-words text-sm font-bold text-[#07655d] hover:underline">{{ $report->title }}</a>
                        <p class="mt-2 break-all text-xs text-slate-500">{{ $report->reference }} · {{ $report->updated_at->copy()->timezone('Asia/Dhaka')->format('d M Y, H:i') }} UTC+06:00</p>
                        <span class="mt-2 inline-block rounded-lg border px-2 py-1 text-xs font-semibold {{ $report->status->badgeClasses() }}">{{ $report->status->label() }}</span>
                    </article>
                @empty
                    <p class="text-sm text-slate-500">{{ __('admin.dashboard.empty') }}</p>
                @endforelse
            </div>
        </section>
    </div>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-200 p-5">
            <div><h2 class="text-xl font-extrabold">{{ __('admin.dashboard.recent') }}</h2><p class="mt-1 text-sm text-slate-500">{{ __('admin.dashboard.recent_help') }}</p></div>
            <a href="{{ route('admin.reports.index') }}" class="text-sm font-bold text-[#07655d] hover:underline">{{ __('admin.dashboard.all_reports') }}</a>
        </div>
        <div class="w-full overflow-x-auto">
            <table class="w-full min-w-[700px] table-fixed text-left text-sm">
                <thead class="bg-slate-50 text-xs font-bold uppercase text-slate-600"><tr>
                    <th scope="col" class="w-1/5 px-4 py-4">{{ __('admin.queue.reference') }}</th>
                    <th scope="col" class="w-[30%] px-4 py-4">{{ __('admin.queue.report_title') }}</th>
                    <th scope="col" class="px-4 py-4">{{ __('admin.queue.category') }}</th>
                    <th scope="col" class="px-4 py-4">{{ __('admin.queue.status') }}</th>
                    <th scope="col" class="px-4 py-4">{{ __('admin.queue.submitted_at') }}</th>
                </tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($recentReports as $report)
                        <tr class="hover:bg-slate-50">
                            <td class="break-words px-4 py-4 align-top font-semibold text-[#07655d]"><a href="{{ route('admin.reports.show', $report) }}" class="hover:underline">{{ $report->reference }}</a></td>
                            <td class="break-words px-4 py-4 align-top font-medium">{{ $report->title }}</td>
                            <td class="break-words px-4 py-4 align-top text-slate-600">{{ $report->category?->label() ?? '—' }}</td>
                            <td class="px-4 py-4 align-top"><span class="inline-block rounded-lg border px-2 py-1 text-xs font-semibold {{ $report->status->badgeClasses() }}">{{ $report->status->label() }}</span></td>
                            <td class="px-4 py-4 align-top text-slate-600">{{ $report->submitted_at?->copy()->timezone('Asia/Dhaka')->format('d M Y') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-5 py-12 text-center text-slate-500">{{ __('admin.dashboard.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section aria-labelledby="quick-links-heading">
        <h2 id="quick-links-heading" class="mb-4 text-xl font-extrabold">{{ __('admin.dashboard.quick') }}</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            @can('manage-trust')<a href="{{ route('trust.admin.index') }}" class="rounded-2xl border border-slate-200 bg-white p-5 font-bold shadow-sm hover:border-[#07655d]">{{ __('admin.dashboard.trust') }}</a>@endcan
            <a href="{{ route('public-reports.index') }}" class="rounded-2xl border border-slate-200 bg-white p-5 font-bold shadow-sm hover:border-[#07655d]">{{ __('admin.dashboard.public') }}</a>
        </div>
    </section>
</div>
@endsection
