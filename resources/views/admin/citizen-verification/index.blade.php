@extends('layouts.admin')

@section('title', __('verification.admin.title').' — Truth Uncovered')

@section('content')
<div class="space-y-6">
    <header>
        <h1 class="text-3xl font-extrabold tracking-tight">{{ __('verification.admin.title') }}</h1>
        <p class="mt-2 text-sm text-slate-600">{{ __('verification.admin.subtitle') }}</p>
    </header>

    <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3" aria-label="{{ __('verification.admin.stats_label') }}">
        @foreach (['total', 'pending', 'under_review', 'approved_citizens', 'rejected', 'revoked'] as $stat)
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-slate-500">{{ __('verification.admin.stats.'.$stat) }}</p>
                <p class="mt-2 text-3xl font-extrabold text-[#07655d]">{{ number_format($stats[$stat]) }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ __('verification.admin.stats_help.'.$stat) }}</p>
            </div>
        @endforeach
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <form method="GET" action="{{ route('admin.citizen-verification.index') }}" class="grid gap-4 md:grid-cols-5">
            <div class="md:col-span-2">
                <label for="cv-search" class="mb-2 block text-sm font-semibold">{{ __('verification.admin.search') }}</label>
                <input id="cv-search" name="search" type="search" maxlength="100" value="{{ $filters['search'] ?? '' }}" placeholder="{{ __('verification.admin.search_placeholder') }}" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-[#07655d] focus:outline-none">
            </div>
            <div>
                <label for="cv-status" class="mb-2 block text-sm font-semibold">{{ __('verification.admin.status') }}</label>
                <select id="cv-status" name="status" class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm">
                    <option value="">{{ __('verification.admin.all_statuses') }}</option>
                    @foreach ($statuses as $status)<option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ $status->label() }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="cv-from" class="mb-2 block text-sm font-semibold">{{ __('verification.admin.from') }}</label>
                <input id="cv-from" name="from" type="date" value="{{ $filters['from'] ?? '' }}" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm">
            </div>
            <div>
                <label for="cv-to" class="mb-2 block text-sm font-semibold">{{ __('verification.admin.to') }}</label>
                <input id="cv-to" name="to" type="date" value="{{ $filters['to'] ?? '' }}" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm">
                @error('to')<p class="mt-2 text-xs text-rose-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="cv-sort" class="mb-2 block text-sm font-semibold">{{ __('verification.admin.sort') }}</label>
                <select id="cv-sort" name="sort" class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm">
                    <option value="oldest" @selected(($filters['sort'] ?? 'oldest') === 'oldest')>{{ __('verification.admin.sort_oldest') }}</option>
                    <option value="newest" @selected(($filters['sort'] ?? '') === 'newest')>{{ __('verification.admin.sort_newest') }}</option>
                </select>
            </div>
            <div class="flex items-end gap-3 md:col-span-4">
                <button type="submit" class="rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054f49]">{{ __('verification.admin.apply') }}</button>
                <a href="{{ route('admin.citizen-verification.index') }}" class="rounded-xl border border-slate-300 px-5 py-3 text-sm font-bold hover:bg-slate-100">{{ __('verification.admin.reset') }}</a>
            </div>
        </form>
    </section>

    <div class="grid items-start gap-6 xl:grid-cols-3">
        <section class="space-y-3 xl:col-span-2" aria-label="{{ __('verification.admin.queue') }}">
            <h2 class="text-lg font-bold">{{ __('verification.admin.queue') }}</h2>
            @forelse ($requests as $item)
                <article class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="min-w-0">
                        <p class="break-words font-bold">{{ $item->user?->name }}</p>
                        <p class="font-mono text-xs text-slate-500">{{ $item->public_reference }}</p>
                        <p class="mt-2 flex items-center gap-1 text-xs text-slate-600">
                            🔒 {{ $item->document ? __('verification.admin.document_available') : __('verification.admin.document_erased') }}
                        </p>
                        <p class="mt-1 text-xs text-slate-500">{{ $item->submitted_at->locale(app()->getLocale())->translatedFormat('d M Y') }}
                            @if ($item->reviewStarter) · {{ __('verification.admin.assigned', ['name' => $item->reviewStarter->name]) }} @endif
                        </p>
                    </div>
                    <div class="flex flex-col items-end gap-2">
                        <span class="rounded-full border px-3 py-1 text-xs font-bold {{ $item->status->badgeClasses() }}">{{ $item->status->label() }}</span>
                        <a href="{{ route('admin.citizen-verification.show', $item) }}" class="text-sm font-bold text-[#07655d] hover:underline">{{ __('verification.admin.review_request') }}</a>
                    </div>
                </article>
            @empty
                <div class="rounded-2xl border border-slate-200 bg-white p-8 text-center">
                    <p class="font-bold">{{ __('verification.admin.empty') }}</p>
                    <p class="mt-2 text-sm text-slate-500">{{ __('verification.admin.empty_help') }}</p>
                </div>
            @endforelse
            {{ $requests->links() }}
            <p class="text-xs text-slate-500">{{ __('verification.admin.no_thumbnails') }}</p>
        </section>

        <aside class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-lg font-bold">{{ __('verification.admin.recent') }}</h2>
            <ol class="mt-3 space-y-2 text-sm">
                @forelse ($recent as $event)
                    <li class="rounded-xl bg-slate-50 px-3 py-2">
                        <span class="font-semibold">{{ $event->label() }}</span>
                        <span class="block font-mono text-xs text-slate-500">{{ $event->verificationRequest?->public_reference }}</span>
                        <span class="block text-xs text-slate-500">{{ $event->created_at->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}</span>
                    </li>
                @empty
                    <li class="text-slate-500">{{ __('verification.admin.no_activity') }}</li>
                @endforelse
            </ol>
        </aside>
    </div>
</div>
@endsection
