@extends('layouts.admin')

@section('title', __('moderation.admin.dashboard.title').' — Truth Uncovered')

@section('content')
<div class="space-y-6">
    @include('admin.moderation._subnav')

    <header class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-extrabold uppercase tracking-wider text-[#07655d]">
                {{ __('moderation.admin.dashboard.eyebrow') }}
            </p>
            <h1 class="mt-1 text-3xl font-extrabold text-[#102f3a]">
                {{ __('moderation.admin.dashboard.title') }}
            </h1>
            <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">
                {{ __('moderation.admin.dashboard.subtitle') }}
            </p>
        </div>

        <div class="flex flex-wrap gap-3">
            <a
                href="{{ route('admin.moderation.queue') }}"
                class="rounded-xl bg-[#07655d] px-4 py-2.5 text-sm font-bold text-white hover:bg-[#054f49]"
            >
                {{ __('moderation.admin.dashboard.open_queue') }}
            </a>
            <a
                href="{{ route('admin.moderation.offenders.index') }}"
                class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-50"
            >
                {{ __('moderation.admin.dashboard.open_offenders') }}
            </a>
        </div>
    </header>

    {{-- Primary 2x2 KPI grid (Screen 2) + detailed workload cards --}}
    @php
        $primaryCards = [
            [
                'label' => __('moderation.admin.dashboard.stats.total_flags'),
                'value' => $stats['total_flags'],
                'help' => __('moderation.admin.dashboard.stats.total_flags_help'),
            ],
            [
                'label' => __('moderation.admin.dashboard.stats.pending_review'),
                'value' => $stats['pending_review'],
                'help' => __('moderation.admin.dashboard.stats.pending_review_help'),
            ],
            [
                'label' => __('moderation.admin.dashboard.stats.hidden_reports'),
                'value' => $stats['hidden_reports'],
                'help' => __('moderation.admin.dashboard.stats.hidden_reports_help'),
            ],
            [
                'label' => __('moderation.admin.dashboard.stats.repeat_offenders'),
                'value' => $stats['repeat_offenders'],
                'help' => __('moderation.admin.dashboard.stats.repeat_offenders_help', ['days' => $windowDays]),
            ],
        ];

        $secondaryCards = [
            [
                'label' => __('moderation.admin.dashboard.stats.high_priority'),
                'value' => $stats['high_priority'],
                'help' => __('moderation.admin.dashboard.stats.high_priority_help'),
            ],
            [
                'label' => __('moderation.admin.dashboard.stats.under_review'),
                'value' => $stats['under_review'],
                'help' => __('moderation.admin.dashboard.stats.under_review_help'),
            ],
            [
                'label' => __('moderation.admin.dashboard.stats.dismissed_cases'),
                'value' => $stats['dismissed_cases'],
                'help' => __('moderation.admin.dashboard.stats.dismissed_cases_help'),
            ],
            [
                'label' => __('moderation.admin.dashboard.stats.active_restrictions'),
                'value' => $stats['active_restrictions'],
                'help' => __('moderation.admin.dashboard.stats.active_restrictions_help'),
            ],
        ];
    @endphp

    <section aria-label="{{ __('moderation.admin.dashboard.title') }}" class="space-y-4">
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach ($primaryCards as $card)
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <p class="text-sm font-medium text-slate-500">{{ $card['label'] }}</p>
                    <p class="mt-2 text-3xl font-extrabold text-[#07655d]">{{ $card['value'] }}</p>
                    <p class="mt-1.5 text-xs text-slate-500">{{ $card['help'] }}</p>
                </div>
            @endforeach
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($secondaryCards as $card)
                <div class="rounded-2xl border border-slate-200 bg-[#f8fbf9] p-4">
                    <p class="text-xs font-bold uppercase tracking-wider text-slate-500">{{ $card['label'] }}</p>
                    <p class="mt-1.5 text-2xl font-extrabold text-[#102f3a]">{{ $card['value'] }}</p>
                    <p class="mt-1 text-xs leading-5 text-slate-500">{{ $card['help'] }}</p>
                </div>
            @endforeach
        </div>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
            <div>
                <h2 class="text-xl font-extrabold text-[#102f3a]">
                    {{ __('moderation.admin.dashboard.queue_heading') }}
                </h2>
                <p class="mt-1 text-sm text-slate-600">
                    {{ __('moderation.admin.dashboard.queue_subtitle', ['threshold' => $queueThreshold]) }}
                </p>
            </div>
            <a href="{{ route('admin.moderation.queue') }}" class="text-sm font-bold text-[#07655d] hover:underline">
                {{ __('moderation.admin.dashboard.open_queue') }} &rarr;
            </a>
        </div>

        <div class="mt-5 space-y-4">
            @forelse ($recentCases as $case)
                @php
                    $topReason = $case->flags
                        ->groupBy(fn ($f) => $f->reason->value)
                        ->sortByDesc->count()
                        ->keys()
                        ->first();
                    $visibility = $case->report?->moderation_visibility ?? \App\Enums\ModerationVisibility::Visible;
                @endphp
                <article class="rounded-2xl border border-slate-200 bg-white p-5 transition hover:border-[#07655d]">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-mono text-xs font-semibold text-slate-500">
                            {{ $case->report?->reference ?? $case->report?->uuid }}
                        </span>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full border px-2.5 py-0.5 text-xs font-bold {{ $case->priority->badgeClasses() }}">
                                {{ $case->priority->label() }}
                            </span>
                            <span class="rounded-full border px-2.5 py-0.5 text-xs font-bold {{ $case->status->badgeClasses() }}">
                                {{ $case->status->label() }}
                            </span>
                            @if ($visibility === \App\Enums\ModerationVisibility::Hidden)
                                <span class="rounded-full border px-2.5 py-0.5 text-xs font-bold {{ $visibility->badgeClasses() }}">
                                    {{ $visibility->label() }}
                                </span>
                            @endif
                        </div>
                    </div>

                    <h3 class="mt-2 text-lg font-extrabold text-[#102f3a]">
                        {{ $case->report?->title }}
                    </h3>

                    @if ($topReason)
                        <p class="mt-1 text-sm text-slate-600">
                            {{ __('moderation.reasons.'.$topReason) }}
                        </p>
                    @endif

                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                        <span class="inline-flex items-center gap-1.5 text-sm font-semibold text-slate-700">
                            <svg class="h-4 w-4 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 21V5m0 0h11l-1.5 4L15 13H4" />
                            </svg>
                            {{ __('moderation.admin.queue.eligible_flags', ['count' => $case->eligible_flag_count]) }}
                        </span>

                        <a
                            href="{{ route('admin.moderation.cases.show', $case) }}"
                            class="text-sm font-bold text-[#07655d] hover:underline"
                        >
                            {{ __('moderation.admin.dashboard.review_report') }}
                        </a>
                    </div>
                </article>
            @empty
                <div class="rounded-xl bg-slate-50 p-6 text-center text-sm text-slate-600">
                    {{ __('moderation.admin.dashboard.empty_queue') }}
                </div>
            @endforelse
        </div>
    </section>

    {{-- Interactive Moderation Threshold Simulator (Screen 5) --}}
    @php
        $highThreshold = max($queueThreshold, (int) config('moderation.high_priority_threshold', 5));
        $initialFlaggers = max(1, min(2, $queueThreshold - 1));
    @endphp
    <section
        class="rounded-2xl border border-slate-800 bg-slate-950 p-6 text-slate-100 shadow-sm"
        data-moderation-simulator
        data-high-threshold="{{ $highThreshold }}"
        data-label-progress="{{ __('moderation.admin.dashboard.simulator.progress_text', ['current' => ':current', 'threshold' => ':threshold']) }}"
        data-label-below-title="{{ __('moderation.admin.dashboard.simulator.below_title') }}"
        data-label-below-detail="{{ __('moderation.admin.dashboard.simulator.below_detail', ['remaining' => ':remaining']) }}"
        data-label-queued-title="{{ __('moderation.admin.dashboard.simulator.queued_title') }}"
        data-label-queued-detail="{{ __('moderation.admin.dashboard.simulator.queued_detail', ['priority' => ':priority']) }}"
        data-priority-normal="{{ __('moderation.priorities.normal') }}"
        data-priority-high="{{ __('moderation.priorities.high') }}"
        data-flags-unit="{{ __('moderation.admin.dashboard.simulator.flags_unit') }}"
    >
        <div class="space-y-1">
            <h2 class="text-xl font-extrabold text-white">
                {{ __('moderation.admin.dashboard.simulator.heading') }}
            </h2>
            <p class="text-sm text-slate-300">
                {{ __('moderation.admin.dashboard.simulator.subheading', ['threshold' => $queueThreshold, 'high' => $highThreshold]) }}
            </p>
        </div>

        <div class="mt-5 rounded-2xl border border-slate-800 bg-slate-900/70 p-5 space-y-5">
            <h3 class="text-sm font-bold text-white">
                {{ __('moderation.admin.dashboard.simulator.title') }}
            </h3>

            <div>
                <div class="flex items-center justify-between text-sm font-medium text-slate-200">
                    <label for="sim-flaggers">{{ __('moderation.admin.dashboard.simulator.flaggers_label') }}</label>
                    <span class="font-bold text-white" data-sim-flaggers-val>{{ $initialFlaggers }}</span>
                </div>
                <input
                    id="sim-flaggers"
                    type="range"
                    min="0"
                    max="10"
                    value="{{ $initialFlaggers }}"
                    data-sim-flaggers
                    class="mt-2 h-2 w-full cursor-pointer accent-[#14b8a6]"
                >
            </div>

            <div>
                <div class="flex items-center justify-between text-sm font-medium text-slate-200">
                    <label for="sim-threshold">{{ __('moderation.admin.dashboard.simulator.threshold_label') }}</label>
                    <span class="font-bold text-white" data-sim-threshold-val>{{ $queueThreshold }} {{ __('moderation.admin.dashboard.simulator.flags_unit') }}</span>
                </div>
                <input
                    id="sim-threshold"
                    type="range"
                    min="1"
                    max="10"
                    value="{{ $queueThreshold }}"
                    data-sim-threshold
                    class="mt-2 h-2 w-full cursor-pointer accent-[#14b8a6]"
                >
                <div class="mt-3 h-2.5 w-full overflow-hidden rounded-full bg-slate-800">
                    <div
                        class="h-full rounded-full bg-[#0f766e] transition-all duration-150"
                        data-sim-bar
                        style="width: {{ (int) min(100, round(($initialFlaggers / max(1, $queueThreshold)) * 100)) }}%"
                    ></div>
                </div>
                <p class="mt-2 text-xs text-slate-400" data-sim-progress>
                    {{ __('moderation.admin.dashboard.simulator.progress_text', ['current' => $initialFlaggers, 'threshold' => $queueThreshold]) }}
                </p>
            </div>

            <div class="border-t border-slate-800 pt-4 space-y-4">
                <div class="flex items-start gap-3">
                    <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full border border-slate-700 text-xs text-slate-300" aria-hidden="true">
                        !
                    </span>
                    <div>
                        <p class="text-sm font-bold text-white" data-sim-status-title>
                            {{ $initialFlaggers < $queueThreshold ? __('moderation.admin.dashboard.simulator.below_title') : __('moderation.admin.dashboard.simulator.queued_title') }}
                        </p>
                        <p class="mt-0.5 text-xs text-slate-300" data-sim-status-detail>
                            {{ $initialFlaggers < $queueThreshold
                                ? __('moderation.admin.dashboard.simulator.below_detail', ['remaining' => max(0, $queueThreshold - $initialFlaggers)])
                                : __('moderation.admin.dashboard.simulator.queued_detail', ['priority' => __('moderation.priorities.normal')]) }}
                        </p>
                    </div>
                </div>

                <dl class="space-y-2.5 text-sm">
                    <div class="flex items-center justify-between gap-4">
                        <dt class="text-slate-400">{{ __('moderation.admin.dashboard.simulator.visibility_label') }}</dt>
                        <dd class="font-bold text-white">{{ __('moderation.admin.dashboard.simulator.visibility_value') }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-4">
                        <dt class="text-slate-400">{{ __('moderation.admin.dashboard.simulator.misconduct_label') }}</dt>
                        <dd class="font-bold text-white">{{ __('moderation.admin.dashboard.simulator.misconduct_value') }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-4">
                        <dt class="text-slate-400">{{ __('moderation.admin.dashboard.simulator.suspension_label') }}</dt>
                        <dd class="font-bold text-white">{{ __('moderation.admin.dashboard.simulator.suspension_value') }}</dd>
                    </div>
                </dl>
            </div>
        </div>
    </section>

    <script>
        (function () {
            const root = document.querySelector('[data-moderation-simulator]');
            if (!root) return;

            const flaggersInput = root.querySelector('[data-sim-flaggers]');
            const thresholdInput = root.querySelector('[data-sim-threshold]');
            const flaggersVal = root.querySelector('[data-sim-flaggers-val]');
            const thresholdVal = root.querySelector('[data-sim-threshold-val]');
            const bar = root.querySelector('[data-sim-bar]');
            const progress = root.querySelector('[data-sim-progress]');
            const statusTitle = root.querySelector('[data-sim-status-title]');
            const statusDetail = root.querySelector('[data-sim-status-detail]');
            const highThreshold = parseInt(root.dataset.highThreshold || '5', 10);

            const render = () => {
                const count = parseInt(flaggersInput.value, 10);
                const threshold = Math.max(1, parseInt(thresholdInput.value, 10));
                const effectiveHigh = Math.max(threshold, highThreshold);
                const pct = Math.min(100, Math.round((count / threshold) * 100));

                flaggersVal.textContent = String(count);
                thresholdVal.textContent = `${threshold} ${root.dataset.flagsUnit}`;
                bar.style.width = `${pct}%`;
                progress.textContent = root.dataset.labelProgress
                    .replace(':current', String(count))
                    .replace(':threshold', String(threshold));

                if (count < threshold) {
                    statusTitle.textContent = root.dataset.labelBelowTitle;
                    statusDetail.textContent = root.dataset.labelBelowDetail.replace(':remaining', String(threshold - count));
                } else {
                    const priorityLabel = count >= effectiveHigh
                        ? root.dataset.priorityHigh
                        : root.dataset.priorityNormal;
                    statusTitle.textContent = root.dataset.labelQueuedTitle;
                    statusDetail.textContent = root.dataset.labelQueuedDetail.replace(':priority', priorityLabel);
                }
            };

            flaggersInput.addEventListener('input', render);
            thresholdInput.addEventListener('input', render);
        })();
    </script>
</div>
@endsection
