@extends('layouts.site')

@section('title', __('heatmap.page_title'))

@section('content')
<div data-heatmap-page class="min-w-0">
    {{-- Section 1: Hero --}}
    <section class="bg-gradient-to-br from-[#f1f8f4] to-[#e8f4ee] py-14">
        <div class="mx-auto max-w-7xl px-5">
            <p class="text-sm font-bold uppercase tracking-widest text-[#07655d]">
                {{ __('heatmap.eyebrow') }}
            </p>
            <h1 class="mt-3 text-4xl font-extrabold leading-tight text-[#102f3a] sm:text-5xl">
                {{ __('heatmap.heading') }}
            </h1>
            <p class="mt-4 max-w-3xl text-lg leading-8 text-slate-600">
                {{ __('heatmap.description') }}
            </p>
        </div>
    </section>

    <section class="mx-auto max-w-7xl space-y-8 px-5 py-10">
        {{-- Section 2: Filter Card --}}
        <div class="rounded-2xl border border-[#d8e3de] bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-xl font-extrabold text-[#102f3a]">{{ __('heatmap.filters.heading') }}</h2>
                <button
                    type="button"
                    data-heatmap-reset-view
                    class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-[#102f3a] hover:border-[#07655d] hover:text-[#07655d]"
                >
                    {{ __('heatmap.filters.reset_view') }}
                </button>
            </div>

            <form data-heatmap-form class="mt-5 grid gap-4 md:grid-cols-2 lg:grid-cols-6">
                <div class="md:col-span-2 lg:col-span-2">
                    <label for="heatmap-place" class="mb-2 block text-sm font-bold text-[#102f3a]">
                        {{ __('heatmap.filters.place') }}
                    </label>
                    <input
                        id="heatmap-place"
                        name="place"
                        type="search"
                        list="heatmap-place-suggestions"
                        maxlength="100"
                        placeholder="{{ __('heatmap.filters.place_placeholder') }}"
                        class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm focus:border-[#07655d] focus:outline-none focus:ring-2 focus:ring-[#07655d]/20"
                    >
                    <datalist id="heatmap-place-suggestions">
                        @foreach ($divisions as $divValue => $divLabel)
                            <option value="{{ $divValue }}">{{ $divLabel }}</option>
                        @endforeach
                        @foreach ($districtsByDivision as $divName => $districtMap)
                            @foreach ($districtMap as $distValue => $distLabel)
                                <option value="{{ $distValue }}">{{ $distLabel }} ({{ $divisions[$divName] ?? $divName }})</option>
                            @endforeach
                        @endforeach
                    </datalist>
                </div>

                <div>
                    <label for="heatmap-division" class="mb-2 block text-sm font-bold text-[#102f3a]">
                        {{ __('heatmap.filters.division') }}
                    </label>
                    <select id="heatmap-division" name="division" class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm">
                        <option value="">{{ __('heatmap.filters.all_divisions') }}</option>
                        @foreach ($divisions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="heatmap-district" class="mb-2 block text-sm font-bold text-[#102f3a]">
                        {{ __('heatmap.filters.district') }}
                    </label>
                    <select id="heatmap-district" name="district" class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm">
                        <option value="">{{ __('heatmap.filters.all_districts') }}</option>
                    </select>
                </div>

                <div>
                    <label for="heatmap-category" class="mb-2 block text-sm font-bold text-[#102f3a]">
                        {{ __('heatmap.filters.category') }}
                    </label>
                    <select id="heatmap-category" name="category" class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm">
                        <option value="">{{ __('heatmap.filters.all_categories') }}</option>
                        @foreach ($categories as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label for="heatmap-start-date" class="mb-2 block text-sm font-bold text-[#102f3a]">
                            {{ __('heatmap.filters.start_date') }}
                        </label>
                        <input id="heatmap-start-date" name="start_date" type="date" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm">
                    </div>
                    <div>
                        <label for="heatmap-end-date" class="mb-2 block text-sm font-bold text-[#102f3a]">
                            {{ __('heatmap.filters.end_date') }}
                        </label>
                        <input id="heatmap-end-date" name="end_date" type="date" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm">
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 pt-1 md:col-span-2 lg:col-span-6">
                    <div class="flex flex-wrap gap-3">
                        <button type="submit" class="rounded-xl bg-[#07655d] px-6 py-3 text-sm font-bold text-white transition hover:bg-[#064e48]">
                            {{ __('heatmap.filters.search_cta') }}
                        </button>
                        <button type="button" data-heatmap-clear class="rounded-xl border border-slate-300 bg-white px-6 py-3 text-sm font-bold text-[#102f3a] hover:bg-slate-50">
                            {{ __('heatmap.filters.clear') }}
                        </button>
                    </div>

                    <p class="text-xs font-semibold text-slate-600">
                        {{ __('heatmap.filters.selected_summary') }}:
                        <span data-heatmap-filter-summary class="font-bold text-[#07655d]">{{ __('heatmap.filters.none_selected') }}</span>
                    </p>
                </div>
            </form>
        </div>

        {{-- Section 3: Summary Cards --}}
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-2xl border border-[#d8e3de] bg-white p-5 shadow-sm">
                <p class="text-xs font-bold uppercase tracking-wider text-slate-500">{{ __('heatmap.summary.total') }}</p>
                <p data-heatmap-total class="mt-2 text-2xl font-extrabold tabular-nums text-[#07655d]">—</p>
            </div>
            <div class="rounded-2xl border border-[#d8e3de] bg-white p-5 shadow-sm">
                <p class="text-xs font-bold uppercase tracking-wider text-slate-500">{{ __('heatmap.summary.regions') }}</p>
                <p data-heatmap-region-count class="mt-2 text-2xl font-extrabold tabular-nums text-[#102f3a]">—</p>
            </div>
            <div class="rounded-2xl border border-[#d8e3de] bg-white p-5 shadow-sm">
                <p class="text-xs font-bold uppercase tracking-wider text-slate-500">{{ __('heatmap.summary.category') }}</p>
                <p data-heatmap-selected-category class="mt-2 text-lg font-extrabold text-[#102f3a]">{{ __('heatmap.filters.all_categories') }}</p>
            </div>
            <div class="rounded-2xl border border-[#d8e3de] bg-white p-5 shadow-sm">
                <p class="text-xs font-bold uppercase tracking-wider text-slate-500">{{ __('heatmap.summary.date_range') }}</p>
                <p data-heatmap-selected-dates class="mt-2 text-sm font-extrabold text-[#102f3a]">{{ __('heatmap.filters.any_date') }}</p>
            </div>
        </div>

        {{-- Status & Fallback Messages --}}
        <div class="space-y-3">
            <div class="flex flex-wrap items-center gap-3">
                <p data-heatmap-status role="status" aria-live="polite" aria-atomic="true" class="text-sm font-semibold text-slate-700">
                    {{ __('heatmap.map.loading') }}
                </p>
                <button type="button" data-heatmap-retry hidden class="rounded-xl border border-[#07655d] px-4 py-2 text-xs font-bold text-[#07655d]">
                    {{ __('heatmap.map.retry') }}
                </button>
            </div>

            <p data-heatmap-provider-notice hidden role="status" class="rounded-2xl border border-amber-200 bg-[#fffbeb] p-4 text-sm font-medium text-[#92400e]"></p>
        </div>

        {{-- Section 4: Interactive Map Card --}}
        <section class="rounded-2xl border border-[#d8e3de] bg-white p-5 shadow-sm sm:p-6" aria-labelledby="heatmap-map-heading">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-4">
                <h2 id="heatmap-map-heading" class="text-xl font-extrabold text-[#102f3a]">{{ __('heatmap.map.heading') }}</h2>
                <span class="text-xs font-medium text-slate-500">{{ __('heatmap.map.attribution_note') }}</span>
            </div>

            <div class="relative">
                <div
                    data-heatmap-canvas
                    aria-label="{{ __('heatmap.map.heading') }}"
                    class="z-10 h-[360px] w-full overflow-hidden rounded-2xl border border-slate-200 bg-[#f4f9f6] sm:h-[460px] lg:h-[540px]"
                ></div>

                <div
                    data-heatmap-empty-overlay
                    hidden
                    role="status"
                    class="pointer-events-none absolute inset-x-4 top-1/2 z-[450] mx-auto max-w-md -translate-y-1/2 rounded-2xl border border-slate-300 bg-white/95 px-6 py-5 text-center shadow-xl backdrop-blur-sm"
                >
                    <p data-heatmap-empty-title class="text-base font-extrabold text-[#102f3a]">{{ __('heatmap.js.no_incident_title') }}</p>
                    <p data-heatmap-empty-subtitle class="mt-1 text-xs leading-5 text-slate-600">{{ __('heatmap.js.no_incident_subtitle') }}</p>
                </div>
            </div>

            {{-- Category-wise Incidents Summary for Searched Place --}}
            <section class="mt-5 rounded-xl border border-[#dcece0] bg-[#f7fbf8] p-4" aria-labelledby="heatmap-category-breakdown-heading">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 id="heatmap-category-breakdown-heading" class="text-sm font-extrabold text-[#102f3a]">
                            {{ __('heatmap.breakdown.category_heading') }}
                        </h3>
                        <p class="text-xs text-slate-600">{{ __('heatmap.breakdown.category_subtitle') }}</p>
                    </div>
                </div>
                <div data-heatmap-category-cards class="mt-3 flex flex-wrap gap-2.5"></div>
                <p data-heatmap-category-empty hidden class="mt-2 text-xs font-semibold text-slate-600">
                    {{ __('heatmap.breakdown.category_empty') }}
                </p>
            </section>

            {{-- Accessible Intensity Legend (color + numeric thresholds) --}}
            <div class="mt-5 rounded-xl border border-slate-200 bg-[#f8fbf9] p-4">
                <p class="text-sm font-bold text-[#102f3a]">{{ __('heatmap.legend.heading') }}</p>
                <div class="mt-3 flex flex-wrap gap-3 text-xs font-bold">
                    <span class="inline-flex items-center gap-2 rounded-full border border-sky-200 bg-sky-50 px-3 py-1.5 text-sky-900">
                        <span class="h-3 w-3 rounded-full bg-[#0284c7]" aria-hidden="true"></span>
                        {{ __('heatmap.legend.tiers.low') }}
                    </span>
                    <span class="inline-flex items-center gap-2 rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-emerald-900">
                        <span class="h-3 w-3 rounded-full bg-[#0d9488]" aria-hidden="true"></span>
                        {{ __('heatmap.legend.tiers.moderate') }}
                    </span>
                    <span class="inline-flex items-center gap-2 rounded-full border border-amber-200 bg-amber-50 px-3 py-1.5 text-amber-900">
                        <span class="h-3 w-3 rounded-full bg-[#ea580c]" aria-hidden="true"></span>
                        {{ __('heatmap.legend.tiers.high') }}
                    </span>
                    <span class="inline-flex items-center gap-2 rounded-full border border-rose-200 bg-rose-50 px-3 py-1.5 text-rose-900">
                        <span class="h-3 w-3 rounded-full bg-[#dc2626]" aria-hidden="true"></span>
                        {{ __('heatmap.legend.tiers.very_high') }}
                    </span>
                </div>
                <p class="mt-2.5 text-xs leading-5 text-slate-600">{{ __('heatmap.legend.scale_note') }}</p>
            </div>
        </section>

        {{-- Section 5: Accessible Regional Breakdown --}}
        <section class="rounded-2xl border border-[#d8e3de] bg-white p-5 shadow-sm sm:p-6" aria-labelledby="heatmap-breakdown-heading">
            <h2 id="heatmap-breakdown-heading" class="text-xl font-extrabold text-[#102f3a]">{{ __('heatmap.breakdown.heading') }}</h2>
            <p class="mt-1 text-sm text-slate-600">{{ __('heatmap.breakdown.subtitle') }}</p>

            <div class="mt-5 grid gap-6 lg:grid-cols-3">
                <div class="overflow-x-auto lg:col-span-2">
                    <table class="w-full min-w-[460px] text-left text-sm">
                        <thead class="bg-[#f4f9f6] text-xs font-bold uppercase tracking-wider text-slate-600">
                            <tr>
                                <th class="px-4 py-3">{{ __('heatmap.breakdown.division') }}</th>
                                <th class="px-4 py-3">{{ __('heatmap.breakdown.district') }}</th>
                                <th class="px-4 py-3">{{ __('heatmap.breakdown.count') }}</th>
                                <th class="px-4 py-3">{{ __('heatmap.breakdown.categories_col') }}</th>
                                <th class="px-4 py-3">{{ __('heatmap.breakdown.intensity') }}</th>
                            </tr>
                        </thead>
                        <tbody data-heatmap-table-body></tbody>
                    </table>
                    <p data-heatmap-table-empty hidden class="mt-4 rounded-xl bg-slate-50 p-4 text-sm text-slate-600">
                        {{ __('heatmap.breakdown.empty') }}
                    </p>
                </div>

                <div data-heatmap-bars class="space-y-4 rounded-2xl border border-slate-100 bg-[#f8fbf9] p-4"></div>
            </div>
        </section>

        {{-- Section 6: Privacy & Educational Explanation --}}
        <section class="rounded-2xl border border-amber-200 bg-[#fffbeb] p-6" aria-labelledby="heatmap-privacy-heading">
            <h2 id="heatmap-privacy-heading" class="text-lg font-extrabold text-[#92400e]">
                {{ __('heatmap.privacy.heading') }}
            </h2>
            <ul class="mt-3 list-inside list-disc space-y-2 text-sm leading-7 text-[#92400e]">
                @foreach (__('heatmap.privacy.items', ['min' => (int) config('maptiler.heatmap.minimum_group_size', 5)]) as $item)
                    <li>{{ $item }}</li>
                @endforeach
            </ul>
        </section>
    </section>
</div>

<script type="application/json" id="heatmap-config">@json($config)</script>
@endsection
