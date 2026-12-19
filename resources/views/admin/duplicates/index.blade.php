@extends('layouts.admin')

@section('title', __('duplicates.heading'))

@section('content')

@include('admin.duplicates._nav', ['active' => 'suggestions'])

<section class="mx-auto max-w-7xl space-y-6 px-5 py-8">

    @include('admin.duplicates._flash')
    @include('admin.duplicates._stats', ['stats' => $stats])

    <p class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs font-semibold text-amber-900">
        {{ __('duplicates.disclaimer') }}
    </p>

    {{-- Filters --}}
    <form method="GET" action="{{ route('duplicates.index') }}"
          class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-4">

        <div class="lg:col-span-2">
            <label for="q" class="mb-1 block text-xs font-bold">{{ __('duplicates.filters.search') }}</label>
            <input id="q" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}"
                   placeholder="{{ __('duplicates.filters.search_placeholder') }}"
                   class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>

        <div>
            <label for="category" class="mb-1 block text-xs font-bold">{{ __('duplicates.filters.category') }}</label>
            <select id="category" name="category" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                <option value="">{{ __('duplicates.filters.all_categories') }}</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->value }}" @selected(($filters['category'] ?? '') === $category->value)>{{ $category->label() }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="status" class="mb-1 block text-xs font-bold">{{ __('duplicates.filters.status') }}</label>
            <select id="status" name="status" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                <option value="">{{ __('duplicates.filters.all_statuses') }}</option>
                @foreach (\App\Models\DuplicateReportMatch::STATUSES as $s)
                    <option value="{{ $s }}" @selected(($filters['status'] ?? '') === $s)>{{ __('duplicates.review_status.'.$s) }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="min" class="mb-1 block text-xs font-bold">{{ __('duplicates.filters.min') }}</label>
            <input id="min" name="min" type="number" min="0" max="100" step="1" value="{{ $filters['min'] ?? '' }}"
                   class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>

        <div>
            <label for="max" class="mb-1 block text-xs font-bold">{{ __('duplicates.filters.max') }}</label>
            <input id="max" name="max" type="number" min="0" max="100" step="1" value="{{ $filters['max'] ?? '' }}"
                   class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>

        <div>
            <label for="from" class="mb-1 block text-xs font-bold">{{ __('duplicates.filters.from') }}</label>
            <input id="from" name="from" type="date" value="{{ $filters['from'] ?? '' }}"
                   class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>

        <div>
            <label for="to" class="mb-1 block text-xs font-bold">{{ __('duplicates.filters.to') }}</label>
            <input id="to" name="to" type="date" value="{{ $filters['to'] ?? '' }}"
                   class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>

        <div>
            <label for="sort" class="mb-1 block text-xs font-bold">{{ __('duplicates.filters.sort') }}</label>
            <select id="sort" name="sort" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                @foreach ($sorts as $s)
                    <option value="{{ $s }}" @selected(($filters['sort'] ?? 'similarity_desc') === $s)>{{ __('duplicates.sort.'.$s) }}</option>
                @endforeach
            </select>
        </div>

        <div class="flex items-end gap-2 lg:col-span-3">
            <button type="submit" class="rounded-xl bg-[#07655d] px-5 py-2 text-sm font-bold text-white hover:bg-[#055149]">
                {{ __('duplicates.filters.apply') }}
            </button>
            <a href="{{ route('duplicates.index') }}" class="rounded-xl border border-slate-300 px-5 py-2 text-sm font-bold text-slate-700">
                {{ __('duplicates.filters.reset') }}
            </a>
        </div>
    </form>

    {{-- Suggestions --}}
    @forelse ($matches as $match)
        @php
            $a = $match->reportA;
            $b = $match->reportB;
            $level = $match->level();
            $levelClasses = match ($level) {
                'high' => 'border-emerald-300 bg-emerald-50 text-emerald-800',
                'possible' => 'border-amber-300 bg-amber-50 text-amber-800',
                default => 'border-slate-300 bg-slate-100 text-slate-700',
            };
            $statusClasses = match ($match->review_status) {
                \App\Models\DuplicateReportMatch::CONFIRMED => 'border-emerald-200 bg-emerald-50 text-emerald-800',
                \App\Models\DuplicateReportMatch::DISMISSED => 'border-slate-300 bg-slate-100 text-slate-700',
                default => 'border-orange-200 bg-orange-50 text-orange-800',
            };
        @endphp

        <article class="rounded-2xl border border-slate-200 bg-white p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="rounded-full border px-3 py-1 text-xs font-bold {{ $statusClasses }}">
                    {{ __('duplicates.review_status.'.$match->review_status) }}
                </span>
                <span class="text-xs text-slate-500">{{ __('duplicates.list.detected_on') }}: {{ $match->created_at->format('Y-m-d H:i') }}</span>
            </div>

            <div class="mt-4 grid gap-3 md:grid-cols-2">
                @foreach ([[__('duplicates.list.original'), $a], [__('duplicates.list.match'), $b]] as [$tag, $r])
                    <div class="rounded-xl bg-[#f5f9f6] p-4">
                        <div class="text-xs font-bold text-slate-500">{{ $tag }} · {{ $r?->reference ?? __('duplicates.list.no_reference') }}</div>
                        <div class="mt-1 font-bold">{{ $r?->title }}</div>
                        <div class="mt-1 text-sm text-slate-600">
                            {{ collect([$r?->district, $r?->category?->label()])->filter()->implode(' · ') ?: __('duplicates.list.unknown') }}
                            @if ($r?->incident_date) · {{ $r->incident_date->format('Y-m-d') }} @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="mt-4 grid items-end gap-4 md:grid-cols-[1fr_auto]">
                <div>
                    <div class="mb-1 flex items-center gap-2 text-sm font-bold">
                        <span>{{ __('duplicates.list.similarity') }}</span>
                        <span class="rounded-full border px-2 py-0.5 text-xs {{ $levelClasses }}">{{ __('duplicates.levels.'.$level) }}</span>
                    </div>
                    @include('admin.duplicates._score-bar', ['label' => __('duplicates.list.similarity'), 'value' => $match->overall_similarity])
                </div>

                <a href="{{ route('duplicates.show', $match->id) }}"
                   class="rounded-xl bg-[#07655d] px-5 py-2.5 text-center text-sm font-bold text-white hover:bg-[#055149]">
                    {{ __('duplicates.list.compare') }}
                </a>
            </div>
        </article>
    @empty
        <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center">
            <div class="text-lg font-bold">{{ __('duplicates.empty.title') }}</div>
            <p class="mt-2 text-sm text-slate-600">{{ __('duplicates.empty.text') }}</p>
        </div>
    @endforelse

    <div>{{ $matches->links() }}</div>
</section>
@endsection
