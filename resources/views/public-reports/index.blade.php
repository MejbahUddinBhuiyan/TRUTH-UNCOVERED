
@extends('layouts.site')

@section('title', __('reports.page_title'))

@section('content')

@php
    $categoryNames = __('reports.category_names');
    $divisionNames = __('reports.division_names');
@endphp

<!-- Page introduction -->
<section class="bg-gradient-to-br from-[#f1f8f4]
                to-[#e3f0e9] py-16">

    <div class="mx-auto max-w-7xl px-5">

        <p class="text-sm font-bold uppercase
                  tracking-widest text-[#07655d]">
            {{ __('reports.eyebrow') }}
        </p>

        <h1 class="mt-4 text-4xl font-extrabold
                   text-[#102f3a] sm:text-5xl">
            {{ __('reports.heading') }}
        </h1>

        <p class="mt-5 max-w-3xl text-lg leading-8
                  text-slate-600">
            {{ __('reports.description') }}
        </p>

        <div class="mt-6 rounded-xl border border-amber-200
                    bg-white/80 p-4 text-sm leading-7
                    text-slate-600">
            {{ __('reports.publication_notice') }}
        </div>

    </div>
</section>

<!-- Main directory -->
<section class="mx-auto max-w-7xl px-5 py-12">

    <!-- Search and filters -->
    <div class="rounded-3xl border border-slate-200
                bg-white p-6 shadow-sm md:p-8">

        <h2 class="text-xl font-extrabold">
            {{ __('reports.search_heading') }}
        </h2>

        <form
            method="GET"
            action="{{ route('public-reports.index') }}"
            class="mt-6 space-y-5"
        >

            <!-- Search -->
            <div>
                <label for="search"
                       class="mb-2 block text-sm font-bold">
                    {{ __('reports.search_label') }}
                </label>

                <input
                    id="search"
                    type="search"
                    name="search"
                    maxlength="100"
                    value="{{ $filters['search'] ?? '' }}"
                    placeholder="{{ __('reports.search_placeholder') }}"
                    class="w-full rounded-xl border
                           border-slate-300 bg-white
                           px-4 py-3 outline-none
                           focus:border-[#07655d]"
                >

                @error('search')
                    <p class="mt-2 text-sm text-red-700"
                       role="alert">
                        {{ $message }}
                    </p>
                @enderror
            </div>

            <!-- Category and division -->
            <div class="grid gap-5 md:grid-cols-2">

                <div>
                    <label for="category"
                           class="mb-2 block text-sm font-bold">
                        {{ __('reports.category') }}
                    </label>

                    <select
                        id="category"
                        name="category"
                        class="w-full rounded-xl border
                               border-slate-300 bg-white
                               px-4 py-3"
                    >
                        <option value="">
                            {{ __('reports.all_categories') }}
                        </option>

                        @foreach ($categories as $category)
                            <option
                                value="{{ $category }}"
                                @selected(
                                    ($filters['category'] ?? '') === $category
                                )
                            >
                                {{ $categoryNames[$category] ?? $category }}
                            </option>
                        @endforeach

                    </select>
                </div>

                <div>
                    <label for="division"
                           class="mb-2 block text-sm font-bold">
                        {{ __('reports.division') }}
                    </label>

                    <select
                        id="division"
                        name="division"
                        class="w-full rounded-xl border
                               border-slate-300 bg-white
                               px-4 py-3"
                    >
                        <option value="">
                            {{ __('reports.all_divisions') }}
                        </option>

                        @foreach ($divisions as $division)
                            <option
                                value="{{ $division }}"
                                @selected(
                                    ($filters['division'] ?? '') === $division
                                )
                            >
                                {{ $divisionNames[$division] ?? $division }}
                            </option>
                        @endforeach

                    </select>
                </div>
            </div>

            <!-- Date filters -->
            <div class="grid gap-5 md:grid-cols-2">

                <div>
                    <label for="from"
                           class="mb-2 block text-sm font-bold">
                        {{ __('reports.date_from') }}
                    </label>

                    <input
                        id="from"
                        type="date"
                        name="from"
                        value="{{ $filters['from'] ?? '' }}"
                        class="w-full rounded-xl border
                               border-slate-300 px-4 py-3"
                    >

                    @error('from')
                        <p class="mt-2 text-sm text-red-700"
                           role="alert">
                            {{ $message }}
                        </p>
                    @enderror
                </div>

                <div>
                    <label for="to"
                           class="mb-2 block text-sm font-bold">
                        {{ __('reports.date_to') }}
                    </label>

                    <input
                        id="to"
                        type="date"
                        name="to"
                        value="{{ $filters['to'] ?? '' }}"
                        class="w-full rounded-xl border
                               border-slate-300 px-4 py-3"
                    >

                    @error('to')
                        <p class="mt-2 text-sm text-red-700"
                           role="alert">
                            {{ $message }}
                        </p>
                    @enderror
                </div>
            </div>

            <!-- Filter actions -->
            <div class="flex flex-wrap gap-3">

                <button
                    type="submit"
                    class="rounded-xl bg-[#07655d]
                           px-7 py-3 font-bold text-white
                           hover:bg-[#054f49]"
                >
                    {{ __('reports.apply_filters') }}
                </button>

                <a
                    href="{{ route('public-reports.index') }}"
                    class="rounded-xl border border-slate-300
                           bg-white px-7 py-3 font-bold
                           hover:bg-slate-100"
                >
                    {{ __('reports.reset') }}
                </a>
            </div>
        </form>
    </div>

    <!-- Results header -->
    <div class="mt-12 flex flex-wrap items-center
                justify-between gap-4">

        <div>
            <h2 class="text-2xl font-extrabold">
                {{ __('reports.results_heading') }}
            </h2>

            <p class="mt-2 text-sm text-slate-500">
                {{ __('reports.results_count', [
                    'count' => $reports->total(),
                ]) }}
            </p>
        </div>

        <span class="rounded-full bg-[#e8f4ee]
                     px-4 py-2 text-xs font-bold
                     text-[#07655d]">
            {{ __('reports.published_badge') }}
        </span>
    </div>

    <!-- Report cards -->
    @if ($reports->count() > 0)

        <div class="mt-7 grid gap-6
                    md:grid-cols-2 lg:grid-cols-3">

            @foreach ($reports as $report)

                <article
                    class="flex h-full flex-col rounded-2xl
                           border border-slate-200 bg-white
                           p-6 shadow-sm transition
                           hover:shadow-md"
                >

                    <div class="flex flex-wrap items-center
                                justify-between gap-2">

                        <span class="rounded-full bg-[#e8f4ee]
                                     px-3 py-1 text-xs
                                     font-bold text-[#07655d]">
                            {{ $categoryNames[$report->category]
                                ?? $report->category }}
                        </span>

                        <span class="text-xs text-slate-500">
                            {{ $report->reference }}
                        </span>
                    </div>

                    <!-- Original report title -->
                    <h3 class="mt-5 text-xl font-extrabold
                               leading-snug text-[#102f3a]">
                        {{ $report->title }}
                    </h3>

                    <!-- Original approved summary -->
                    <p class="mt-4 flex-1 text-sm leading-7
                              text-slate-600">
                        {{ \Illuminate\Support\Str::limit(
                            $report->summary,
                            170
                        ) }}
                    </p>

                    <div class="mt-6 border-t border-slate-100
                                pt-5 text-sm">

                        <p class="font-semibold text-slate-700">
                            {{ $divisionNames[$report->division]
                                ?? $report->division }}

                            @if ($report->district)
                                · {{ $divisionNames[$report->district]
                                    ?? $report->district }}
                            @endif
                        </p>

                        @if ($report->incident_date)
                            <p class="mt-2 text-slate-500">
                                {{ __('reports.incident') }}:

                                {{ $report->incident_date
                                    ->locale(app()->getLocale())
                                    ->translatedFormat('d F Y') }}
                            </p>
                        @endif

                        @if ($report->published_at)
                            <p class="mt-2 text-slate-500">
                                {{ __('reports.published') }}:

                                {{ $report->published_at
                                    ->locale(app()->getLocale())
                                    ->translatedFormat('d F Y') }}
                            </p>
                        @endif
                    </div>

                    <!-- Details button -->
                    <a
                        href="{{ route('public-reports.show', [
                            'reference' => $report->reference
                        ]) }}"
                        class="mt-5 inline-flex items-center
                               justify-center rounded-xl
                               bg-[#07655d] px-5 py-3
                               text-sm font-bold text-white
                               transition hover:bg-[#054f49]"
                    >
                        {{ __('reports.view_details') }}

                        <span class="ml-2" aria-hidden="true">
                            &rarr;
                        </span>
                    </a>

                </article>

            @endforeach

        </div>

        <!-- Localized pagination -->
        @if ($reports->hasPages())

            @php
                $startPage = max(1, $reports->currentPage() - 2);
                $endPage = min(
                    $reports->lastPage(),
                    $reports->currentPage() + 2
                );
            @endphp

            <nav
                class="mt-10 flex flex-wrap items-center
                       justify-center gap-2"
                aria-label="{{ __('reports.pagination_label') }}"
            >

                @if ($reports->onFirstPage())
                    <span class="rounded-lg border border-slate-200
                                 px-4 py-2 text-sm text-slate-400">
                        {{ __('reports.previous') }}
                    </span>
                @else
                    <a
                        href="{{ $reports->previousPageUrl() }}"
                        class="rounded-lg border border-slate-300
                               px-4 py-2 text-sm font-semibold
                               hover:bg-slate-100"
                    >
                        {{ __('reports.previous') }}
                    </a>
                @endif

                @for ($page = $startPage; $page <= $endPage; $page++)

                    <a
                        href="{{ $reports->url($page) }}"
                        @if ($page === $reports->currentPage())
                            aria-current="page"
                        @endif
                        class="rounded-lg border px-4 py-2
                               text-sm font-bold
                               {{ $page === $reports->currentPage()
                                   ? 'border-[#07655d] bg-[#07655d] text-white'
                                   : 'border-slate-300 hover:bg-slate-100' }}"
                    >
                        {{ $page }}
                    </a>

                @endfor

                @if ($reports->hasMorePages())
                    <a
                        href="{{ $reports->nextPageUrl() }}"
                        class="rounded-lg border border-slate-300
                               px-4 py-2 text-sm font-semibold
                               hover:bg-slate-100"
                    >
                        {{ __('reports.next') }}
                    </a>
                @else
                    <span class="rounded-lg border border-slate-200
                                 px-4 py-2 text-sm text-slate-400">
                        {{ __('reports.next') }}
                    </span>
                @endif

            </nav>

            <p class="mt-3 text-center text-xs text-slate-500">
                {{ __('reports.page_number', [
                    'current' => $reports->currentPage(),
                    'last' => $reports->lastPage(),
                ]) }}
            </p>

        @endif

    @else

        <!-- Empty results -->
        <div class="mt-8 rounded-3xl border border-slate-200
                    bg-white px-6 py-16 text-center">

            <h3 class="text-2xl font-extrabold">
                {{ __('reports.empty_heading') }}
            </h3>

            <p class="mx-auto mt-4 max-w-md text-slate-600">
                {{ __('reports.empty_description') }}
            </p>

            <a
                href="{{ route('public-reports.index') }}"
                class="mt-7 inline-block rounded-xl
                       bg-[#07655d] px-6 py-3
                       font-bold text-white"
            >
                {{ __('reports.clear_filters') }}
            </a>

        </div>

    @endif

</section>

@endsection
