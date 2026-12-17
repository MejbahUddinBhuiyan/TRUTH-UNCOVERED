@extends('layouts.site')
@use('App\Support\TrustDisplay')
@use('App\Support\CasePresentation')

@section('title', __('report_making.page_title_index'))

@section('content')
<div data-case-list-page data-case-login-url="{{ route('login') }}">

<section class="bg-gradient-to-br from-[#f1f8f4] to-[#e3f0e9] py-14">
    <div class="mx-auto flex max-w-7xl flex-wrap items-end justify-between gap-6 px-5">
        <div>
            <p class="text-xs font-extrabold uppercase tracking-widest text-[#07655d]">
                {{ __('report_making.eyebrow') }}
            </p>
            <h1 class="mt-3 text-3xl font-extrabold text-[#102f3a] sm:text-5xl">
                {{ __('report_making.index_heading') }}
            </h1>
            <p class="mt-4 max-w-2xl text-base leading-7 text-slate-600">
                {{ __('report_making.index_intro') }}
            </p>
        </div>

        <a
            href="{{ route('reports.create') }}"
            class="inline-flex items-center gap-2 rounded-xl bg-[#07655d] px-6 py-3.5 text-sm font-bold text-white shadow-sm transition hover:bg-[#054f49]"
        >
            {{ __('report_making.actions.new_report') }} &rarr;
        </a>
    </div>
</section>

<section class="mx-auto max-w-7xl space-y-8 px-5 py-10">
    @include('reports.partials._offline-recovery')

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

    {{-- Summary cards --}}
    <div class="grid gap-4 sm:grid-cols-3">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-slate-500">
                {{ __('report_making.stats.total') }}
            </p>
            <p class="mt-2 text-3xl font-extrabold text-[#102f3a]">
                {{ TrustDisplay::number($counts['total']) }}
            </p>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-slate-500">
                {{ __('report_making.stats.drafts') }}
            </p>
            <p class="mt-2 text-3xl font-extrabold text-amber-700">
                {{ TrustDisplay::number($counts['drafts']) }}
            </p>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-slate-500">
                {{ __('report_making.stats.submitted') }}
            </p>
            <p class="mt-2 text-3xl font-extrabold text-[#07655d]">
                {{ TrustDisplay::number($counts['submitted']) }}
            </p>
        </div>
    </div>

    {{-- Search & filters --}}
    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
        <form method="GET" action="{{ route('reports.index') }}" class="grid gap-4 md:grid-cols-5">
            <div class="md:col-span-2">
                <label for="search" class="mb-1.5 block text-xs font-bold text-slate-600">
                    {{ __('report_making.filters.search_label') }}
                </label>
                <input
                    id="search"
                    type="search"
                    name="search"
                    maxlength="100"
                    value="{{ $filters['search'] ?? '' }}"
                    placeholder="{{ __('report_making.filters.search_placeholder') }}"
                    class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm outline-none focus:border-[#07655d]"
                >
            </div>

            <div>
                <label for="status" class="mb-1.5 block text-xs font-bold text-slate-600">
                    {{ __('report_making.filters.status_label') }}
                </label>
                <select
                    id="status"
                    name="status"
                    class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-[#07655d]"
                >
                    <option value="">{{ __('report_making.filters.all_statuses') }}</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>
                            {{ $status->label() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="category" class="mb-1.5 block text-xs font-bold text-slate-600">
                    {{ __('report_making.filters.category_label') }}
                </label>
                <select
                    id="category"
                    name="category"
                    class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-[#07655d]"
                >
                    <option value="">{{ __('report_making.filters.all_categories') }}</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->value }}" @selected(($filters['category'] ?? '') === $category->value)>
                            {{ $category->label() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-end gap-2">
                <button
                    type="submit"
                    class="flex-1 rounded-xl bg-[#07655d] px-4 py-2.5 text-sm font-bold text-white hover:bg-[#054f49]"
                >
                    {{ __('report_making.actions.apply_filters') }}
                </button>
                <a
                    href="{{ route('reports.index') }}"
                    class="rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-50"
                >
                    {{ __('report_making.actions.reset_filters') }}
                </a>
            </div>
        </form>
    </div>

    {{-- Report list --}}
    @if ($reports->isEmpty())
        <div class="rounded-3xl border border-dashed border-slate-300 bg-white p-12 text-center">
            <h2 class="text-xl font-extrabold text-[#102f3a]">
                {{ __('report_making.list.empty_heading') }}
            </h2>
            <p class="mx-auto mt-2 max-w-md text-sm text-slate-600">
                {{ __('report_making.list.empty_description') }}
            </p>
            <a
                href="{{ route('reports.create') }}"
                class="mt-6 inline-flex items-center gap-2 rounded-xl bg-[#07655d] px-6 py-3 text-sm font-bold text-white hover:bg-[#054f49]"
            >
                {{ __('report_making.list.start_first') }} &rarr;
            </a>
        </div>
    @else
        <div class="space-y-4">
            @foreach ($reports as $report)
                <article class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm transition hover:border-[#07655d]/40">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div class="min-w-0 flex-1 space-y-2">
                            <div class="flex flex-wrap items-center gap-2.5">
                                @include('reports.partials._status-badge', ['status' => $report->status])

                                @if ($report->category)
                                    <span class="rounded-full bg-[#eff7f2] px-3 py-1 text-xs font-bold text-[#07655d]">
                                        {{ $report->category->label() }}
                                    </span>
                                @endif

                                <span class="font-mono text-xs font-semibold text-slate-500">
                                    {{ $report->reference ?? __('report_making.list.not_submitted_ref') }}
                                </span>
                            </div>

                            <h2 class="text-lg font-extrabold text-[#102f3a] break-words">
                                {{ $report->title ?: __('report_making.details.draft_badge') }}
                            </h2>

                            @if ($report->isSubmitted() && $report->submitted_at && filled($report->reference))
                                <p class="text-base font-semibold leading-7 text-[#07655d]">
                                    {{ __('cases.ui.current_stage') }}:
                                    {{ $report->effectiveCaseStage()?->label() }}
                                </p>
                                @if (in_array($report->status->value, ['under_review', 'needs_info', 'rejected'], true))
                                    <p class="font-semibold text-slate-700">{{ $report->status->label() }}</p>
                                @endif
                                <p class="text-sm leading-6 text-slate-600">
                                    {{ __('cases.ui.last_updated') }}:
                                    {{ CasePresentation::date(CasePresentation::lastUpdated($report)) }}
                                </p>
                            @endif

                            <div class="flex flex-wrap gap-x-5 gap-y-1 text-xs text-slate-500">
                                @if ($report->division)
                                    <span>
                                        {{ TrustDisplay::division($report->division) }}@if ($report->district), {{ TrustDisplay::district($report->district) }}@endif
                                    </span>
                                @endif

                                @if ($report->submitted_at)
                                    <span>
                                        {{ __('report_making.list.submitted_on') }}:
                                        {{ $report->submitted_at->locale(app()->getLocale())->translatedFormat('d M Y') }}
                                    </span>
                                @else
                                    <span>
                                        {{ __('report_making.list.updated_on') }}:
                                        {{ $report->updated_at->copy()->timezone('Asia/Dhaka')->locale(app()->getLocale())->translatedFormat('d M Y') }}
                                    </span>
                                @endif
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            @if ($report->isSubmitted() && $report->submitted_at && filled($report->reference))
                                <a href="{{ route('reports.case', $report) }}" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-[#07655d] px-4 py-3 text-base font-bold text-white hover:bg-[#054f49]" data-track-case>
                                    @include('cases._icon', ['icon' => 'case_stage_changed'])
                                    {{ __('cases.ui.track_case') }}
                                </a>
                            @endif
                            <a
                                href="{{ route('reports.show', $report) }}"
                                class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-[#102f3a] hover:border-[#07655d] hover:text-[#07655d]"
                            >
                                {{ __('report_making.actions.view_details') }}
                            </a>

                            @if ($report->isEditable())
                                <a
                                    href="{{ route('reports.edit', $report) }}"
                                    class="rounded-xl bg-[#07655d] px-4 py-2 text-xs font-bold text-white hover:bg-[#054f49]"
                                >
                                    {{ __('report_making.actions.edit_draft') }}
                                </a>

                                <form
                                    method="POST"
                                    action="{{ route('reports.destroy', $report) }}"
                                    onsubmit="return confirm('{{ __('report_making.actions.delete_confirm') }}')"
                                >
                                    @csrf
                                    @method('DELETE')
                                    <button
                                        type="submit"
                                        class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2 text-xs font-bold text-rose-700 hover:bg-rose-100"
                                    >
                                        {{ __('report_making.actions.delete_draft') }}
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>
                </article>
            @endforeach
        </div>

        <div class="pt-4">
            {{ $reports->links() }}
        </div>
    @endif
</section>

</div>
@endsection
