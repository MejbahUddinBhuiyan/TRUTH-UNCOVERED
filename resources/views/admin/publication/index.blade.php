@extends('layouts.admin')

@section('title', __('admin.publication.title').' — Truth Uncovered')

@section('content')
<div class="space-y-6">
    <header>
        <h1 class="text-3xl font-extrabold">{{ __('admin.publication.title') }}</h1>
        <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">{{ __('admin.publication.subtitle') }}</p>
    </header>
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <form method="GET" action="{{ route('admin.publication.index') }}" class="grid items-end gap-4 md:grid-cols-3">
            <div>
                <label for="publication-search" class="mb-2 block text-sm font-semibold">{{ __('admin.publication.search') }}</label>
                <input id="publication-search" name="search" type="search" maxlength="150" value="{{ $filters['search'] ?? '' }}" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm">
            </div>
            <div>
                <label for="publication-state" class="mb-2 block text-sm font-semibold">{{ __('admin.publication.state') }}</label>
                <select id="publication-state" name="state" class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm">
                    <option value="">{{ __('admin.publication.all_states') }}</option>
                    @foreach ($states as $candidate)
                        <option value="{{ $candidate }}" @selected(($filters['state'] ?? '') === $candidate)>{{ __('admin.publication.states.'.$candidate) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex flex-wrap gap-3">
                <button class="rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054f49]">{{ __('admin.queue.apply') }}</button>
                <a href="{{ route('admin.publication.index') }}" class="rounded-xl border border-slate-300 px-5 py-3 text-sm font-semibold">{{ __('admin.queue.reset') }}</a>
            </div>
        </form>
        @if ($errors->any())
            <ul role="alert" class="mt-4 list-inside list-disc text-sm text-rose-700">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        @endif
    </section>
    <p class="text-sm text-slate-600">{{ __('admin.queue.results', ['count' => $reports->total()]) }}</p>
    <div class="grid gap-4 xl:grid-cols-2">
        @forelse ($reports as $report)
            <article class="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="break-all text-xs font-bold text-[#07655d]">{{ $report->reference }}</p>
                    <span class="rounded-lg bg-slate-100 px-3 py-1 text-xs font-semibold">{{ __('admin.publication.states.'.$report->publication_state) }}</span>
                </div>
                <h2 class="mt-3 break-words text-lg font-bold">{{ $report->title }}</h2>
                <p class="mt-3 text-sm text-slate-600">{{ __('admin.review.current_status') }}: {{ $report->status->label() }}</p>
                <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-slate-500">{{ __('admin.publication.authorization') }}</dt><dd class="mt-1 font-semibold">{{ __('admin.publication.'.($report->publicationReview?->publication_requested ? 'recorded' : 'not_recorded')) }}</dd></div>
                    <div><dt class="text-slate-500">{{ __('admin.publication.privacy') }}</dt><dd class="mt-1 font-semibold">{{ __('admin.publication.'.($report->publicationReview?->privacy_cleared ? 'cleared' : 'not_cleared')) }}</dd></div>
                </dl>
                <a href="{{ route('admin.publication.show', $report) }}" class="mt-5 inline-block rounded-xl bg-[#07655d] px-4 py-3 text-sm font-bold text-white hover:bg-[#054f49]">{{ __('admin.publication.manage') }}</a>
            </article>
        @empty
            <div class="rounded-2xl border border-slate-200 bg-white p-8 text-center xl:col-span-2">
                <h2 class="font-bold">{{ __('admin.publication.empty') }}</h2>
                <p class="mt-2 text-sm text-slate-500">{{ __('admin.publication.empty_help') }}</p>
            </div>
        @endforelse
    </div>
    {{ $reports->links() }}
</div>
@endsection
