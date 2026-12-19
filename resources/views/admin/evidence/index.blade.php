@extends('layouts.admin')

@section('title', __('admin.evidence.title').' — Truth Uncovered')

@section('content')
<div class="space-y-6">
    <header>
        <h1 class="text-3xl font-extrabold tracking-tight">{{ __('admin.evidence.title') }}</h1>
        <p class="mt-2 text-sm text-slate-600">{{ __('admin.evidence.subtitle') }}</p>
    </header>

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <form method="GET" action="{{ route('admin.evidence.index') }}" class="space-y-4">
            <div class="grid gap-4 md:grid-cols-3">
                <div>
                    <label for="search" class="mb-2 block text-sm font-semibold">{{ __('admin.evidence.search') }}</label>
                    <input id="search" name="search" type="search" maxlength="150" value="{{ $filters['search'] ?? '' }}" placeholder="{{ __('admin.evidence.search_placeholder') }}" @error('search') aria-invalid="true" aria-describedby="search-error" @enderror class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-[#07655d] focus:outline-none">
                    @error('search') <p id="search-error" class="mt-2 text-sm text-rose-700">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="status" class="mb-2 block text-sm font-semibold">{{ __('admin.queue.status') }}</label>
                    <select id="status" name="status" @error('status') aria-invalid="true" aria-describedby="status-error" @enderror class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm">
                        <option value="">{{ __('admin.queue.all_statuses') }}</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                    @error('status') <p id="status-error" class="mt-2 text-sm text-rose-700">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="kind" class="mb-2 block text-sm font-semibold">{{ __('admin.evidence.kind') }}</label>
                    <select id="kind" name="kind" @error('kind') aria-invalid="true" aria-describedby="kind-error" @enderror class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm">
                        <option value="">{{ __('admin.evidence.all_kinds') }}</option>
                        @foreach ($kinds as $kind)
                            <option value="{{ $kind->value }}" @selected(($filters['kind'] ?? '') === $kind->value)>{{ $kind->label() }}</option>
                        @endforeach
                    </select>
                    @error('kind') <p id="kind-error" class="mt-2 text-sm text-rose-700">{{ $message }}</p> @enderror
                </div>
            </div>
            <div class="flex flex-wrap gap-3">
                <button type="submit" class="rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054f49]">{{ __('admin.queue.apply') }}</button>
                <a href="{{ route('admin.evidence.index') }}" class="rounded-xl border border-slate-300 px-5 py-3 text-sm font-semibold hover:bg-slate-50">{{ __('admin.queue.reset') }}</a>
            </div>
        </form>
    </section>

    <p class="text-sm text-slate-600">{{ __('admin.queue.results', ['count' => $reports->total()]) }}</p>
    <div class="grid gap-4 xl:grid-cols-2">
        @forelse ($reports as $report)
            <article class="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="break-all text-xs font-bold text-[#07655d]">{{ $report->reference }}</p>
                    <span class="rounded-lg border px-3 py-1 text-xs font-semibold {{ $report->status->badgeClasses() }}">{{ $report->status->label() }}</span>
                </div>
                <h2 class="mt-3 break-words text-lg font-bold">{{ $report->title }}</h2>
                <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-slate-500">{{ __('admin.evidence.item_count') }}</dt><dd class="mt-1 font-semibold">{{ $report->evidence_items_count }}</dd></div>
                    <div><dt class="text-slate-500">{{ __('admin.evidence.latest_upload') }}</dt><dd class="mt-1 font-semibold">{{ \Illuminate\Support\Carbon::parse($report->latest_evidence_at)->locale(app()->getLocale())->translatedFormat('d F Y, H:i') }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-slate-500">{{ __('admin.evidence.kind') }}</dt><dd class="mt-1 font-semibold">{{ $report->evidenceItems->pluck('kind')->unique()->map(fn ($kind) => $kind->label())->implode(', ') }}</dd></div>
                </dl>
                <div class="mt-5 flex flex-wrap gap-3 text-sm font-bold text-[#07655d]">
                    <a href="{{ route('admin.evidence.show', $report) }}" class="rounded-xl bg-[#07655d] px-4 py-2 text-white hover:bg-[#054f49]">{{ __('admin.evidence.inspect') }}</a>
                    <a href="{{ route('admin.reports.show', $report) }}" class="rounded-xl border border-slate-200 px-4 py-2 hover:bg-slate-50">{{ __('admin.evidence.report') }}</a>
                </div>
            </article>
        @empty
            <div class="rounded-2xl border border-slate-200 bg-white p-8 text-center xl:col-span-2">
                <h2 class="font-bold">{{ __('admin.evidence.empty_title') }}</h2>
                <p class="mt-2 text-sm text-slate-500">{{ __('admin.evidence.empty_text') }}</p>
            </div>
        @endforelse
    </div>
    {{ $reports->links() }}
</div>
@endsection
