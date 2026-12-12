@extends('layouts.admin')

@section('title', __('moderation.admin.show.title').' — Truth Uncovered')

@section('content')
<div class="space-y-6">
    @include('admin.moderation._subnav')

    <div>
        <a href="{{ route('admin.moderation.queue') }}" class="text-sm font-bold text-[#07655d] hover:underline">
            &larr; {{ __('moderation.admin.show.back') }}
        </a>
    </div>

    @php
        $visibility = $report->moderation_visibility ?? \App\Enums\ModerationVisibility::Visible;
    @endphp

    <header class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-mono text-xs font-bold text-slate-500">
                        {{ $report->reference ?? $report->uuid }}
                    </span>
                    <span class="rounded-full border px-2.5 py-0.5 text-xs font-bold {{ $case->priority->badgeClasses() }}">
                        {{ $case->priority->label() }}
                    </span>
                    <span class="rounded-full border px-2.5 py-0.5 text-xs font-bold {{ $case->status->badgeClasses() }}">
                        {{ $case->status->label() }}
                    </span>
                </div>

                <h1 class="mt-2 text-2xl font-extrabold text-[#102f3a] sm:text-3xl">
                    {{ $report->title }}
                </h1>

                <p class="mt-2 text-sm leading-6 text-slate-600">
                    {{ \Illuminate\Support\Str::limit($report->description, 260) }}
                </p>
            </div>

            <div class="flex flex-wrap gap-2">
                <a
                    href="{{ route('admin.reports.show', $report) }}"
                    class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50"
                >
                    {{ __('admin.audit.open_report') }}
                </a>
                @if ($report->user && ! $report->user->isAdmin())
                    <a
                        href="{{ route('admin.moderation.offenders.show', $report->user) }}"
                        class="rounded-xl border border-[#07655d] bg-[#f1f8f4] px-4 py-2 text-xs font-bold text-[#07655d] hover:bg-[#e3f0e9]"
                    >
                        {{ __('moderation.admin.show.manage_author_offender') }}
                    </a>
                @endif
            </div>
        </div>

        <div class="mt-5 grid gap-4 sm:grid-cols-3">
            <div class="rounded-xl bg-[#f1f8f4] p-4">
                <p class="text-xs font-semibold text-slate-600">{{ __('moderation.admin.show.eligible_flags') }}</p>
                <p class="mt-1 text-2xl font-extrabold text-[#07655d]">{{ $case->eligible_flag_count }}</p>
            </div>
            <div class="rounded-xl bg-[#f1f8f4] p-4">
                <p class="text-xs font-semibold text-slate-600">{{ __('moderation.admin.show.current_visibility') }}</p>
                <p class="mt-1 text-2xl font-extrabold {{ $visibility === \App\Enums\ModerationVisibility::Hidden ? 'text-rose-700' : 'text-[#07655d]' }}">
                    {{ $visibility->label() }}
                </p>
            </div>
            <div class="rounded-xl bg-slate-50 p-4">
                <p class="text-xs font-semibold text-slate-600">{{ __('moderation.admin.show.assigned_admin') }}</p>
                <p class="mt-1 text-base font-bold text-[#102f3a]">
                    {{ $case->assignedAdmin?->name ?? __('moderation.admin.queue.unassigned') }}
                </p>
            </div>
        </div>
    </header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-extrabold text-[#102f3a]">
                    {{ __('moderation.admin.show.reason_distribution') }}
                </h2>

                <div class="mt-4 space-y-4">
                    @foreach ($reasonDistribution as $item)
                        @php
                            $percent = (int) round(($item['count'] / $maxReasonCount) * 100);
                        @endphp
                        <div>
                            <div class="flex items-center justify-between text-sm font-medium text-slate-700">
                                <span>{{ $item['reason']->label() }}</span>
                                <span class="font-bold text-[#102f3a]">{{ $item['count'] }}</span>
                            </div>
                            <div class="mt-1.5 h-2.5 w-full overflow-hidden rounded-full bg-slate-200">
                                <div class="h-full rounded-full bg-[#07655d]" style="width: {{ $percent }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-extrabold text-[#102f3a]">
                    {{ __('moderation.admin.show.decision_heading') }}
                </h2>
                <p class="mt-1 text-sm text-slate-600">
                    {{ __('moderation.admin.show.decision_help') }}
                </p>

                @if ($case->status === \App\Enums\ModerationStatus::PendingReview)
                    <form
                        method="POST"
                        action="{{ route('admin.moderation.cases.start-review', $case) }}"
                        data-admin-action
                        class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-4"
                    >
                        @csrf
                        <input type="hidden" name="version" value="{{ $case->version }}">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <span class="text-sm font-semibold text-amber-950">
                                {{ \App\Enums\ModerationStatus::PendingReview->label() }}
                            </span>
                            <button type="submit" class="rounded-xl bg-[#07655d] px-4 py-2 text-xs font-bold text-white hover:bg-[#054f49]">
                                {{ __('moderation.admin.show.start_review_cta') }}
                            </button>
                        </div>
                    </form>
                @endif

                <form
                    method="POST"
                    action="{{ route('admin.moderation.cases.decide', $case) }}"
                    data-admin-action
                    class="mt-5 space-y-5"
                >
                    @csrf
                    <input type="hidden" name="version" value="{{ $case->version }}">

                    <div class="space-y-2.5">
                        @php
                            $availableActions = [
                                \App\Enums\ModerationAction::DismissFlags,
                                \App\Enums\ModerationAction::HideReport,
                                \App\Enums\ModerationAction::UpholdFlags,
                                \App\Enums\ModerationAction::RestoreReport,
                                \App\Enums\ModerationAction::LeavePending,
                            ];
                        @endphp

                        @foreach ($availableActions as $decisionAction)
                            @if ($decisionAction === \App\Enums\ModerationAction::RestoreReport && $visibility !== \App\Enums\ModerationVisibility::Hidden)
                                @continue
                            @endif
                            @if ($decisionAction === \App\Enums\ModerationAction::HideReport && $visibility === \App\Enums\ModerationVisibility::Hidden)
                                @continue
                            @endif
                            <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-slate-200 p-3.5 text-sm font-semibold text-[#102f3a] hover:border-[#07655d]">
                                <input
                                    type="radio"
                                    name="action"
                                    value="{{ $decisionAction->value }}"
                                    @checked(old('action') === $decisionAction->value)
                                    class="h-4 w-4 text-[#07655d]"
                                >
                                <span>{{ $decisionAction->label() }}</span>
                            </label>
                        @endforeach
                        @error('action')
                            <p class="text-sm font-semibold text-rose-700" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-3">
                        <label class="flex items-start gap-2.5 text-sm font-semibold text-[#102f3a]">
                            <input
                                type="checkbox"
                                name="confirm_violation"
                                value="1"
                                @checked(old('confirm_violation'))
                                class="mt-0.5 h-4 w-4 rounded text-[#07655d]"
                            >
                            <span>{{ __('moderation.admin.show.confirm_violation_label') }}</span>
                        </label>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label for="violation-scope" class="mb-1 block text-xs font-semibold text-slate-600">
                                    {{ __('moderation.admin.show.violation_scope_label') }}
                                </label>
                                <select id="violation-scope" name="violation_scope" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                                    <option value="report_author" @selected(old('violation_scope', 'report_author') === 'report_author')>
                                        {{ __('moderation.admin.show.scope_report_author') }}
                                    </option>
                                    <option value="flag_misuse" @selected(old('violation_scope') === 'flag_misuse')>
                                        {{ __('moderation.admin.show.scope_flag_misuse') }}
                                    </option>
                                </select>
                            </div>

                            <div>
                                <label for="target-user-id" class="mb-1 block text-xs font-semibold text-slate-600">
                                    {{ __('moderation.admin.show.target_user_label') }}
                                </label>
                                <select id="target-user-id" name="target_user_id" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                                    <option value="">{{ __('moderation.admin.queue.all') }}</option>
                                    @foreach ($flags->unique('flagged_by_user_id') as $flag)
                                        @if ($flag->flagger)
                                            <option value="{{ $flag->flagger->id }}" @selected((string) old('target_user_id') === (string) $flag->flagger->id)>
                                                USR-{{ str_pad((string) $flag->flagger->id, 5, '0', STR_PAD_LEFT) }} ({{ $flag->flagger->name }})
                                            </option>
                                        @endif
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label for="decision-reason" class="mb-2 block text-sm font-bold text-[#102f3a]">
                            {{ __('moderation.admin.show.reason_field') }}
                        </label>
                        <textarea
                            id="decision-reason"
                            name="reason"
                            rows="4"
                            required
                            minlength="10"
                            maxlength="2000"
                            placeholder="{{ __('moderation.admin.show.reason_placeholder') }}"
                            class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm"
                        >{{ old('reason') }}</textarea>
                        @error('reason')
                            <p class="mt-1.5 text-sm font-semibold text-rose-700" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <p class="text-xs leading-5 text-slate-600">
                        {{ __('moderation.admin.show.lifecycle_notice') }}
                    </p>

                    <button
                        type="submit"
                        class="w-full rounded-xl bg-[#07655d] px-6 py-3 text-sm font-bold text-white transition hover:bg-[#054f49]"
                    >
                        {{ __('moderation.admin.show.record_decision') }}
                    </button>
                </form>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-extrabold text-[#102f3a]">
                    {{ __('moderation.admin.show.flag_details_heading') }}
                </h2>
                <p class="mt-1 text-xs leading-5 text-slate-500">
                    {{ __('moderation.admin.show.submitted_flags_note') }}
                </p>

                <div class="mt-4 space-y-3">
                    @foreach ($flags as $flag)
                        <div class="rounded-xl border border-slate-200 p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                <span class="font-bold text-[#102f3a]">{{ $flag->reason->label() }}</span>
                                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 font-semibold text-slate-700">
                                    {{ $flag->review_status->label() }}
                                </span>
                            </div>
                            <p class="mt-2 text-sm text-slate-700">
                                {{ $flag->additional_details ?: __('moderation.admin.show.no_details') }}
                            </p>
                            <p class="mt-1.5 font-mono text-xs text-slate-400">
                                {{ __('moderation.admin.offenders.account_label', ['id' => str_pad((string) $flag->flagged_by_user_id, 5, '0', STR_PAD_LEFT)]) }}
                                · {{ $flag->created_at?->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}
                            </p>
                        </div>
                    @endforeach
                </div>
            </section>
        </div>

        <aside class="space-y-6">
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-base font-extrabold text-[#102f3a]">
                    {{ __('moderation.admin.show.signals_heading') }}
                </h2>
                <p class="mt-1.5 text-xs leading-5 text-slate-600">
                    {{ __('moderation.admin.show.signals_disclaimer') }}
                </p>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex items-center justify-between gap-2">
                        <dt class="text-slate-600">{{ __('moderation.admin.show.burst_signal') }}</dt>
                        <dd class="font-bold">{{ $signals['burst_flagging'] ? __('admin.audit.yes') : __('admin.audit.no') }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <dt class="text-slate-600">{{ __('moderation.admin.show.prior_dismissed_signal') }}</dt>
                        <dd class="font-bold">{{ $signals['prior_dismissed_flags'] }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <dt class="text-slate-600">{{ __('moderation.admin.show.author_violations') }}</dt>
                        <dd class="font-bold">{{ $authorViolationCount }}</dd>
                    </div>
                </dl>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-base font-extrabold text-[#102f3a]">
                    {{ __('moderation.admin.show.decisions_history') }}
                </h2>
                <div class="mt-3 space-y-3">
                    @forelse ($case->decisions as $decision)
                        <div class="rounded-xl bg-slate-50 p-3 text-xs">
                            <p class="font-bold text-[#102f3a]">{{ $decision->action->label() }}</p>
                            <p class="mt-1 text-slate-600">{{ $decision->decision_reason }}</p>
                            <p class="mt-1 text-slate-400">
                                {{ $decision->administrator?->name }} · {{ $decision->created_at?->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}
                            </p>
                        </div>
                    @empty
                        <p class="text-xs text-slate-500">{{ __('moderation.admin.show.no_decisions_yet') }}</p>
                    @endforelse
                </div>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-base font-extrabold text-[#102f3a]">
                    {{ __('moderation.admin.show.timeline_heading') }}
                </h2>
                <ol class="mt-3 space-y-3 border-l-2 border-slate-200 pl-4 text-xs">
                    @foreach ($timeline as $entry)
                        <li>
                            <p class="font-bold text-[#102f3a]">{{ $entry['label'] }}</p>
                            @if ($entry['detail'])
                                <p class="mt-0.5 text-slate-600">{{ $entry['detail'] }}</p>
                            @endif
                            @if ($entry['timestamp'])
                                <p class="mt-0.5 text-slate-400">
                                    {{ $entry['timestamp']->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}
                                </p>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </section>
        </aside>
    </div>
</div>
@endsection
