@extends('layouts.admin')

@section('title', $offender->name.' — '.__('moderation.admin.offenders.title'))

@section('content')
<div class="space-y-6">
    @include('admin.moderation._subnav')

    <div>
        <a href="{{ route('admin.moderation.offenders.index') }}" class="text-sm font-bold text-[#07655d] hover:underline">
            &larr; {{ __('moderation.admin.offenders.back') }}
        </a>
    </div>

    <header class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="space-y-1">
            <h1 class="text-2xl font-extrabold text-[#102f3a]">{{ __('moderation.admin.offenders.title') }}</h1>
            <p class="text-sm text-slate-600">{{ __('moderation.admin.offenders.subtitle', ['days' => $windowDays, 'threshold' => (int) config('moderation.repeat_offender_threshold', 3)]) }}</p>
        </div>

        <div class="mt-5 flex flex-wrap items-center justify-between gap-4 border-t border-slate-100 pt-5">
            <div class="flex items-center gap-3.5">
                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-[#e6f4ef] text-[#07655d]" aria-hidden="true">
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M20 21a8 8 0 0 0-16 0M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z" />
                    </svg>
                </span>
                <div>
                    <h2 class="text-xl font-extrabold text-[#102f3a]">{{ $offender->name }}</h2>
                    <p class="text-sm text-slate-500">
                        {{ $offender->email }} · {{ __('moderation.admin.offenders.account_label', ['id' => str_pad((string) $offender->id, 5, '0', STR_PAD_LEFT)]) }}
                    </p>
                </div>
            </div>
            <span class="rounded-full border border-orange-200 bg-orange-50 px-3 py-1 text-xs font-bold text-orange-800">
                {{ __('moderation.recommendations.'.$recommendation) }}
            </span>
        </div>

        <div class="mt-5 grid gap-4 sm:grid-cols-3">
            <div class="rounded-xl bg-[#f1f8f4] p-4">
                <p class="text-xs font-semibold text-slate-600">{{ __('moderation.admin.offenders.confirmed_violations') }} ({{ $windowDays }}d)</p>
                <p class="mt-1 text-2xl font-extrabold text-[#07655d]">{{ $confirmedCount }}</p>
            </div>
            <div class="rounded-xl bg-[#f1f8f4] p-4">
                <p class="text-xs font-semibold text-slate-600">{{ __('moderation.admin.offenders.warnings') }}</p>
                <p class="mt-1 text-2xl font-extrabold text-[#07655d]">{{ $warningsCount }}</p>
            </div>
            <div class="rounded-xl bg-[#f1f8f4] p-4">
                <p class="text-xs font-semibold text-slate-600">{{ __('moderation.admin.offenders.restrictions') }}</p>
                <p class="mt-1 text-2xl font-extrabold text-[#07655d]">{{ $priorRestrictionsCount }}</p>
            </div>
        </div>
    </header>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-lg font-extrabold text-[#102f3a]">
                {{ __('moderation.admin.offenders.confirmed_history') }}
            </h2>

            <div class="mt-4 divide-y divide-slate-100">
                @forelse ($confirmedDecisions as $decision)
                    <div class="flex items-start gap-3 py-3.5 text-sm">
                        <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-[#f1f8f4] text-[#07655d]" aria-hidden="true">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5.586a1 1 0 0 1 .707.293l5.414 5.414a1 1 0 0 1 .293.707V19a2 2 0 0 1-2 2Z" />
                            </svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-bold text-[#102f3a]">
                                    {{ $decision->report?->reference ?? $decision->report?->uuid }} — {{ $decision->action->label() }}
                                </span>
                                @if ($decision->moderationCase)
                                    <a href="{{ route('admin.moderation.cases.show', $decision->moderationCase) }}" class="text-xs font-bold text-[#07655d] hover:underline">
                                        {{ __('moderation.admin.dashboard.review_report') }}
                                    </a>
                                @endif
                            </div>
                            <p class="mt-1 text-xs leading-5 text-slate-600">{{ $decision->decision_reason }}</p>
                            <p class="mt-1 text-xs text-slate-400">
                                {{ $decision->administrator?->name }} · {{ $decision->created_at?->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}
                            </p>
                        </div>
                    </div>
                @empty
                    <p class="py-4 text-sm text-slate-500">{{ __('moderation.admin.offenders.no_confirmed') }}</p>
                @endforelse
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-lg font-extrabold text-[#102f3a]">
                {{ __('moderation.admin.offenders.actions_heading') }}
            </h2>

            <form
                method="POST"
                action="{{ route('admin.moderation.offenders.actions.store', $offender) }}"
                data-admin-action
                class="mt-4 space-y-4"
            >
                @csrf

                <div class="space-y-2.5">
                    @foreach ($actionTypes as $type)
                        <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-slate-200 p-3.5 text-sm font-semibold text-[#102f3a] transition hover:border-[#07655d]">
                            <input
                                type="radio"
                                name="action"
                                value="{{ $type->value }}"
                                @checked(old('action') === $type->value)
                                class="h-4 w-4 text-[#07655d]"
                            >
                            <span>{{ $type->label() }}</span>
                        </label>
                    @endforeach
                    @error('action')
                        <p class="text-sm font-semibold text-rose-700" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="restriction-duration-days" class="mb-1.5 block text-sm font-bold text-[#102f3a]">
                        {{ __('moderation.admin.offenders.duration_days') }}
                    </label>
                    <input
                        id="restriction-duration-days"
                        name="duration_days"
                        type="number"
                        min="1"
                        max="{{ (int) config('moderation.max_restriction_days', 365) }}"
                        value="{{ old('duration_days', (int) config('moderation.default_restriction_days', 7)) }}"
                        class="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm"
                    >
                    @error('duration_days')
                        <p class="mt-1.5 text-sm font-semibold text-rose-700" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="offender-action-reason" class="mb-1.5 block text-sm font-bold text-[#102f3a]">
                        {{ __('moderation.admin.offenders.reason_label') }}
                    </label>
                    <textarea
                        id="offender-action-reason"
                        name="reason"
                        rows="4"
                        required
                        minlength="10"
                        maxlength="2000"
                        placeholder="{{ __('moderation.admin.offenders.reason_placeholder') }}"
                        class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm"
                    >{{ old('reason') }}</textarea>
                    @error('reason')
                        <p class="mt-1.5 text-sm font-semibold text-rose-700" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <p class="text-xs leading-5 text-slate-600">
                    {{ __('moderation.admin.offenders.actions_footer') }}
                </p>

                <button
                    type="submit"
                    class="w-full rounded-xl bg-[#07655d] px-6 py-3 text-sm font-bold text-white transition hover:bg-[#054f49]"
                >
                    {{ __('moderation.admin.offenders.apply_action') }}
                </button>
            </form>
        </section>
    </div>

    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-extrabold text-[#102f3a]">
            {{ __('moderation.admin.offenders.history_heading') }}
        </h2>

        <div class="mt-4 space-y-4">
            @forelse ($actions as $userAction)
                <article class="rounded-xl border border-slate-200 p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="rounded-full border px-2.5 py-0.5 text-xs font-bold {{ $userAction->action_type->badgeClasses() }}">
                            {{ $userAction->action_type->label() }}
                        </span>
                        <span class="text-xs text-slate-500">
                            {{ $userAction->created_at?->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}
                        </span>
                    </div>

                    <p class="mt-2 text-sm text-slate-700">{{ $userAction->reason }}</p>

                    <div class="mt-2 flex flex-wrap gap-4 text-xs text-slate-500">
                        <span>{{ __('admin.audit.administrator') }}: {{ $userAction->administrator?->name }}</span>
                        @if ($userAction->expires_at)
                            <span>
                                {{ __('moderation.admin.offenders.expires_label', ['date' => $userAction->expires_at->locale(app()->getLocale())->translatedFormat('d M Y, H:i')]) }}
                            </span>
                        @endif
                    </div>

                    @if ($userAction->revoked_at)
                        <p class="mt-2 rounded-lg bg-slate-50 p-2.5 text-xs text-slate-700">
                            {{ __('moderation.admin.offenders.revoked_label', [
                                'date' => $userAction->revoked_at->locale(app()->getLocale())->translatedFormat('d M Y, H:i'),
                                'admin' => $userAction->revokedByAdmin?->name ?? 'Admin',
                            ]) }} — {{ $userAction->revocation_reason }}
                        </p>
                    @elseif ($userAction->isCurrentlyActive())
                        <form
                            method="POST"
                            action="{{ route('admin.moderation.actions.revoke', $userAction) }}"
                            data-admin-action
                            class="mt-3 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-3"
                        >
                            @csrf
                            <input
                                type="text"
                                name="reason"
                                required
                                minlength="10"
                                maxlength="2000"
                                placeholder="{{ __('moderation.admin.offenders.revoke_reason_placeholder') }}"
                                class="min-w-[260px] flex-1 rounded-xl border border-slate-300 px-3 py-2 text-xs"
                            >
                            <button type="submit" class="rounded-xl border border-rose-300 bg-rose-50 px-3.5 py-2 text-xs font-bold text-rose-800 hover:bg-rose-100">
                                {{ __('moderation.admin.offenders.revoke_cta') }}
                            </button>
                        </form>
                    @endif
                </article>
            @empty
                <p class="text-sm text-slate-500">{{ __('moderation.admin.offenders.no_actions') }}</p>
            @endforelse
        </div>
    </section>
</div>
@endsection
