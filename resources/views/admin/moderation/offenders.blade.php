@extends('layouts.admin')

@section('title', __('moderation.admin.offenders.title').' — Truth Uncovered')

@section('content')
<div class="space-y-6">
    @include('admin.moderation._subnav')

    <header>
        <h1 class="text-3xl font-extrabold text-[#102f3a]">
            {{ __('moderation.admin.offenders.title') }}
        </h1>
        <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">
            {{ __('moderation.admin.offenders.subtitle', ['days' => $windowDays, 'threshold' => $threshold]) }}
        </p>
    </header>

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <form method="GET" action="{{ route('admin.moderation.offenders.index') }}" class="flex flex-wrap items-end gap-4">
            <div class="min-w-[220px] flex-1">
                <label for="offender-search" class="mb-2 block text-sm font-semibold">
                    {{ __('moderation.admin.offenders.search_label') }}
                </label>
                <input
                    id="offender-search"
                    name="search"
                    type="search"
                    maxlength="150"
                    value="{{ $filters['search'] ?? '' }}"
                    placeholder="{{ __('moderation.admin.offenders.search_placeholder') }}"
                    class="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm"
                >
            </div>

            <div class="w-64">
                <label for="offender-status" class="mb-2 block text-sm font-semibold">
                    {{ __('moderation.admin.offenders.filter_status') }}
                </label>
                <select id="offender-status" name="status" class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm">
                    <option value="">{{ __('moderation.admin.offenders.filter_all') }}</option>
                    <option value="restricted" @selected(($filters['status'] ?? '') === 'restricted')>
                        {{ __('moderation.admin.offenders.filter_restricted') }}
                    </option>
                    <option value="recommended" @selected(($filters['status'] ?? '') === 'recommended')>
                        {{ __('moderation.admin.offenders.filter_recommended') }}
                    </option>
                </select>
            </div>

            <div class="flex gap-3">
                <button type="submit" class="rounded-xl bg-[#07655d] px-5 py-2.5 text-sm font-bold text-white hover:bg-[#054f49]">
                    {{ __('moderation.admin.queue.apply') }}
                </button>
                <a href="{{ route('admin.moderation.offenders.index') }}" class="rounded-xl border border-slate-300 px-5 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                    {{ __('moderation.admin.queue.reset') }}
                </a>
            </div>
        </form>
    </section>

    <div class="space-y-4">
        @forelse ($offenders as $offender)
            <article class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-lg font-extrabold text-[#102f3a]">{{ $offender->name }}</h2>
                        @if (($offender->active_restrictions_count ?? 0) > 0)
                            <span class="rounded-full border border-rose-200 bg-rose-50 px-2.5 py-0.5 text-xs font-bold text-rose-800">
                                {{ __('moderation.admin.offenders.active_badge') }}
                            </span>
                        @endif
                    </div>
                    <p class="text-xs text-slate-500">
                        {{ $offender->email }} · {{ __('moderation.admin.offenders.account_label', ['id' => str_pad((string) $offender->id, 5, '0', STR_PAD_LEFT)]) }}
                    </p>
                    <div class="flex flex-wrap gap-4 pt-1 text-xs font-semibold text-slate-700">
                        <span>{{ __('moderation.admin.offenders.confirmed_violations') }}: {{ $offender->confirmed_violations_count ?? 0 }}</span>
                        <span>{{ __('moderation.admin.offenders.warnings') }}: {{ $offender->warnings_count ?? 0 }}</span>
                    </div>
                </div>

                <a
                    href="{{ route('admin.moderation.offenders.show', $offender) }}"
                    class="inline-flex shrink-0 items-center rounded-xl bg-[#07655d] px-4 py-2.5 text-sm font-bold text-white hover:bg-[#054f49]"
                >
                    {{ __('moderation.admin.offenders.inspect') }}
                </a>
            </article>
        @empty
            <div class="rounded-2xl border border-slate-200 bg-white p-8 text-center">
                <h2 class="font-bold text-[#102f3a]">{{ __('moderation.admin.offenders.empty_title') }}</h2>
                <p class="mt-2 text-sm text-slate-600">{{ __('moderation.admin.offenders.empty_body') }}</p>
            </div>
        @endforelse
    </div>

    <div>
        {{ $offenders->links() }}
    </div>
</div>
@endsection
