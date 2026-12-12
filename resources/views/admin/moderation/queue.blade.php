@extends('layouts.admin')

@section('title', __('moderation.admin.queue.title').' — Truth Uncovered')

@section('content')
<div class="space-y-6">
    @include('admin.moderation._subnav')

    <header>
        <h1 class="text-3xl font-extrabold text-[#102f3a]">
            {{ __('moderation.admin.queue.title') }}
        </h1>
        <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">
            {{ __('moderation.admin.queue.subtitle') }}
        </p>
    </header>

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <form method="GET" action="{{ route('admin.moderation.queue') }}" class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div>
                    <label for="queue-search" class="mb-2 block text-sm font-semibold">
                        {{ __('moderation.admin.queue.search_label') }}
                    </label>
                    <input
                        id="queue-search"
                        name="search"
                        type="search"
                        maxlength="150"
                        value="{{ $filters['search'] ?? '' }}"
                        placeholder="{{ __('moderation.admin.queue.search_placeholder') }}"
                        class="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm"
                    >
                </div>

                <div>
                    <label for="queue-category" class="mb-2 block text-sm font-semibold">
                        {{ __('moderation.admin.queue.category') }}
                    </label>
                    <select id="queue-category" name="category" class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm">
                        <option value="">{{ __('moderation.admin.queue.all') }}</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->value }}" @selected(($filters['category'] ?? '') === $category->value)>
                                {{ $category->label() }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="queue-reason" class="mb-2 block text-sm font-semibold">
                        {{ __('moderation.admin.queue.reason') }}
                    </label>
                    <select id="queue-reason" name="reason" class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm">
                        <option value="">{{ __('moderation.admin.queue.all') }}</option>
                        @foreach ($reasons as $reason)
                            <option value="{{ $reason->value }}" @selected(($filters['reason'] ?? '') === $reason->value)>
                                {{ $reason->label() }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="queue-priority" class="mb-2 block text-sm font-semibold">
                        {{ __('moderation.admin.queue.priority') }}
                    </label>
                    <select id="queue-priority" name="priority" class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm">
                        <option value="">{{ __('moderation.admin.queue.all') }}</option>
                        @foreach ($priorities as $priority)
                            <option value="{{ $priority->value }}" @selected(($filters['priority'] ?? '') === $priority->value)>
                                {{ $priority->label() }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="queue-status" class="mb-2 block text-sm font-semibold">
                        {{ __('moderation.admin.queue.status') }}
                    </label>
                    <select id="queue-status" name="status" class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm">
                        <option value="">{{ __('moderation.admin.queue.all') }}</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>
                                {{ $status->label() }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="queue-from" class="mb-2 block text-sm font-semibold">
                        {{ __('moderation.admin.queue.from') }}
                    </label>
                    <input
                        id="queue-from"
                        name="from"
                        type="date"
                        value="{{ $filters['from'] ?? '' }}"
                        class="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm"
                    >
                </div>

                <div>
                    <label for="queue-to" class="mb-2 block text-sm font-semibold">
                        {{ __('moderation.admin.queue.to') }}
                    </label>
                    <input
                        id="queue-to"
                        name="to"
                        type="date"
                        value="{{ $filters['to'] ?? '' }}"
                        class="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm"
                    >
                </div>

                <div>
                    <label for="queue-sort" class="mb-2 block text-sm font-semibold">
                        {{ __('moderation.admin.queue.sort') }}
                    </label>
                    <select id="queue-sort" name="sort" class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm">
                        @foreach (['priority', 'newest', 'oldest', 'most_flagged'] as $sortOption)
                            <option value="{{ $sortOption }}" @selected(($filters['sort'] ?? 'priority') === $sortOption)>
                                {{ __('moderation.admin.queue.sort_options.'.$sortOption) }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <div class="w-36">
                    <label for="queue-min-flags" class="mb-1 block text-xs font-semibold text-slate-600">
                        {{ __('moderation.admin.queue.min_flags') }}
                    </label>
                    <input
                        id="queue-min-flags"
                        name="min_flags"
                        type="number"
                        min="1"
                        max="100"
                        value="{{ $filters['min_flags'] ?? '' }}"
                        class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                    >
                </div>

                <div class="mt-5 flex flex-wrap gap-3">
                    <button type="submit" class="rounded-xl bg-[#07655d] px-5 py-2.5 text-sm font-bold text-white hover:bg-[#054f49]">
                        {{ __('moderation.admin.queue.apply') }}
                    </button>
                    <a href="{{ route('admin.moderation.queue') }}" class="rounded-xl border border-slate-300 px-5 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        {{ __('moderation.admin.queue.reset') }}
                    </a>
                </div>
            </div>
        </form>

        @if ($errors->any())
            <ul role="alert" class="mt-4 list-inside list-disc text-sm text-rose-700">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif
    </section>

    <p class="text-sm font-semibold text-slate-600">
        {{ __('moderation.admin.queue.results_count', ['count' => $cases->total()]) }}
    </p>

    <div class="space-y-4">
        @forelse ($cases as $case)
            @php
                $report = $case->report;
                $visibility = $report?->moderation_visibility ?? \App\Enums\ModerationVisibility::Visible;
                $reasonsSummary = $case->flags
                    ->groupBy(fn ($f) => $f->reason->label())
                    ->map(fn ($items, $label) => $label.' ('.$items->count().')')
                    ->take(3)
                    ->implode(', ');
            @endphp
            <article class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="min-w-0 flex-1 space-y-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-mono text-xs font-bold text-slate-500">
                            {{ $report?->reference ?? $report?->uuid }}
                        </span>
                        <span class="rounded-full border px-2.5 py-0.5 text-xs font-bold {{ $case->priority->badgeClasses() }}">
                            {{ $case->priority->label() }}
                        </span>
                        <span class="rounded-full border px-2.5 py-0.5 text-xs font-bold {{ $case->status->badgeClasses() }}">
                            {{ $case->status->label() }}
                        </span>
                        <span class="rounded-full border px-2.5 py-0.5 text-xs font-bold {{ $visibility->badgeClasses() }}">
                            {{ $visibility->label() }}
                        </span>
                    </div>

                    <h2 class="text-lg font-extrabold text-[#102f3a]">
                        {{ $report?->title }}
                    </h2>

                    <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-600">
                        @if ($report?->category)
                            <span>{{ $report->category->label() }}</span>
                        @endif
                        <span class="font-semibold">{{ __('moderation.admin.queue.eligible_flags', ['count' => $case->eligible_flag_count]) }}</span>
                        @if ($reasonsSummary !== '')
                            <span>{{ $reasonsSummary }}</span>
                        @endif
                        <span>
                            {{ $case->assignedAdmin
                                ? __('moderation.admin.queue.assigned_to', ['name' => $case->assignedAdmin->name])
                                : __('moderation.admin.queue.unassigned') }}
                        </span>
                        @if ($case->queued_at)
                            <span>{{ __('moderation.admin.queue.queued_at', ['date' => $case->queued_at->locale(app()->getLocale())->translatedFormat('d M Y')]) }}</span>
                        @endif
                    </div>
                </div>

                <a
                    href="{{ route('admin.moderation.cases.show', $case) }}"
                    class="inline-flex shrink-0 items-center rounded-xl bg-[#07655d] px-4 py-2.5 text-sm font-bold text-white hover:bg-[#054f49]"
                >
                    {{ __('moderation.admin.dashboard.review_report') }}
                </a>
            </article>
        @empty
            <div class="rounded-2xl border border-slate-200 bg-white p-8 text-center">
                <h2 class="font-bold text-[#102f3a]">{{ __('moderation.admin.queue.empty_title') }}</h2>
                <p class="mt-2 text-sm text-slate-600">{{ __('moderation.admin.queue.empty_body') }}</p>
            </div>
        @endforelse
    </div>

    <div>
        {{ $cases->links() }}
    </div>
</div>
@endsection
