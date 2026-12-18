
@extends('layouts.admin')

@section('title', __('admin.queue.title').' — Truth Uncovered')

@section('content')

@php
    $sortKeys = [
        'newest',
        'oldest',
        'updated',
        'incident_newest',
        'incident_oldest',
        'reference',
        'status',
        'category',
        'division',
    ];

    $bn = app()->getLocale() === 'bn';

    $reviewLabel = $bn ? 'রিপোর্ট দেখুন' : 'Review Report';
    $actionLabel = $bn ? 'পর্যালোচনা' : 'Action';
@endphp

<div class="space-y-6">

    {{-- Page heading --}}
    <section>
        <h1 class="text-3xl font-extrabold tracking-tight text-[#102f3a]">
            {{ __('admin.queue.title') }}
        </h1>

        <p class="mt-2 text-sm text-slate-600">
            {{ __('admin.queue.subtitle') }}
        </p>
    </section>

    {{-- Search, filters and sorting --}}
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">

        <form method="GET"
              action="{{ route('admin.reports.index') }}"
              class="space-y-5">

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">

                {{-- Search --}}
                <div>
                    <label for="search"
                           class="mb-2 block text-sm font-semibold">
                        {{ __('admin.queue.search') }}
                    </label>

                    <input
                        id="search"
                        name="search"
                        type="search"
                        maxlength="150"
                        value="{{ $filters['search'] ?? '' }}"
                        placeholder="{{ __('admin.queue.search_placeholder') }}"
                        class="w-full rounded-xl border border-slate-300
                               bg-white px-4 py-3 text-sm
                               focus:border-[#07655d] focus:outline-none"
                    >
                </div>

                {{-- Status --}}
                <div>
                    <label for="status"
                           class="mb-2 block text-sm font-semibold">
                        {{ __('admin.queue.status') }}
                    </label>

                    <select
                        id="status"
                        name="status"
                        class="w-full rounded-xl border border-slate-300
                               bg-white px-4 py-3 text-sm"
                    >
                        <option value="">
                            {{ __('admin.queue.all_statuses') }}
                        </option>

                        @foreach ($statuses as $status)
                            <option
                                value="{{ $status->value }}"
                                @selected(
                                    ($filters['status'] ?? '') === $status->value
                                )
                            >
                                {{ $status->label() }}
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- Category --}}
                <div>
                    <label for="category"
                           class="mb-2 block text-sm font-semibold">
                        {{ __('admin.queue.category') }}
                    </label>

                    <select
                        id="category"
                        name="category"
                        class="w-full rounded-xl border border-slate-300
                               bg-white px-4 py-3 text-sm"
                    >
                        <option value="">
                            {{ __('admin.queue.all_categories') }}
                        </option>

                        @foreach ($categories as $category)
                            <option
                                value="{{ $category->value }}"
                                @selected(
                                    ($filters['category'] ?? '') === $category->value
                                )
                            >
                                {{ $category->label() }}
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- Division --}}
                <div>
                    <label for="division"
                           class="mb-2 block text-sm font-semibold">
                        {{ __('admin.queue.division') }}
                    </label>

                    <select
                        id="division"
                        name="division"
                        class="w-full rounded-xl border border-slate-300
                               bg-white px-4 py-3 text-sm"
                    >
                        <option value="">
                            {{ __('admin.queue.all_divisions') }}
                        </option>

                        @foreach ($divisions as $division)
                            <option
                                value="{{ $division }}"
                                @selected(
                                    ($filters['division'] ?? '') === $division
                                )
                            >
                                {{ $division }}
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- Extended filters (Multi-Admin Verification) --}}
                @include('admin.reports.partials._queue_filters')

                {{-- Sorting --}}
                <div>
                    <label for="sort"
                           class="mb-2 block text-sm font-semibold">
                        {{ __('admin.queue.sort') }}
                    </label>

                    <select
                        id="sort"
                        name="sort"
                        class="w-full rounded-xl border border-slate-300
                               bg-white px-4 py-3 text-sm"
                    >
                        @foreach ($sortKeys as $key)
                            <option
                                value="{{ $key }}"
                                @selected($sort === $key)
                            >
                                {{ __('admin.queue.sort_options.'.$key) }}
                            </option>
                        @endforeach
                    </select>
                </div>

            </div>

            {{-- Filter actions --}}
            <div class="flex flex-wrap items-center gap-3">

                <button
                    type="submit"
                    class="rounded-xl bg-[#07655d] px-6 py-3
                           text-sm font-bold text-white
                           hover:bg-[#054e48]"
                >
                    {{ __('admin.queue.apply') }}
                </button>

                <a
                    href="{{ route('admin.reports.index') }}"
                    class="rounded-xl border border-slate-300
                           px-6 py-3 text-sm font-bold
                           text-slate-700 hover:bg-slate-50"
                >
                    {{ __('admin.queue.reset') }}
                </a>

            </div>

        </form>
    </section>

    {{-- Selected filter indicators (Multi-Admin Verification) --}}
    @include('admin.reports.partials._active_filters')

    {{-- Report results --}}
    <section class="overflow-hidden rounded-2xl border border-slate-200
                    bg-white shadow-sm">

        <div class="flex flex-wrap items-center justify-between
                    gap-3 border-b border-slate-200 p-5">

            <h2 class="text-lg font-extrabold">
                {{ __('admin.queue.results', [
                    'count' => $reports->total(),
                ]) }}
            </h2>

            <span class="text-xs text-slate-500">
                {{ __('admin.queue.read_only') }}
            </span>
        </div>

        @if ($reports->isEmpty())

            {{-- Empty results --}}
            <div class="px-6 py-16 text-center">

                <h3 class="text-lg font-bold">
                    {{ __('admin.queue.empty_title') }}
                </h3>

                <p class="mt-2 text-sm text-slate-500">
                    {{ __('admin.queue.empty_text') }}
                </p>

            </div>

        @else

            {{-- Desktop report table --}}
            <div class="hidden overflow-x-auto md:block">

                <table class="w-full min-w-[1000px] text-left text-sm">

                    <thead class="bg-slate-50 text-xs font-bold
                                  uppercase tracking-wide text-slate-600">

                        <tr>
                            <th scope="col" class="px-4 py-4">
                                {{ __('admin.queue.reference') }}
                            </th>

                            <th scope="col" class="px-4 py-4">
                                {{ __('admin.queue.report_title') }}
                            </th>

                            <th scope="col" class="px-4 py-4">
                                {{ __('admin.queue.category') }}
                            </th>

                            <th scope="col" class="px-4 py-4">
                                {{ __('admin.queue.location') }}
                            </th>

                            <th scope="col" class="px-4 py-4">
                                {{ __('admin.queue.status') }}
                            </th>

                            <th scope="col" class="px-4 py-4">
                                {{ __('admin.queue.submitted_at') }}
                            </th>

                            {{-- NEW: Review action column --}}
                            <th scope="col" class="px-4 py-4">
                                {{ $actionLabel }}
                            </th>
                        </tr>

                    </thead>

                    <tbody class="divide-y divide-slate-100">

                        @foreach ($reports as $report)

                            <tr class="hover:bg-slate-50">

                                {{-- Report reference --}}
                                <td class="px-4 py-4 font-semibold text-[#07655d]">
                                    {{ $report->reference }}
                                </td>

                                {{-- Report title --}}
                                <td class="max-w-xs break-words px-4 py-4 font-medium">
                                    {{ $report->title }}
                            @include('admin.reports.partials._queue_badges')
                                    @include('admin.reports.partials._queue_badges')
                                </td>

                                {{-- Category --}}
                                <td class="px-4 py-4">
                                    {{ $report->category?->label() ?? '—' }}
                                </td>

                                {{-- Location --}}
                                <td class="px-4 py-4">

                                    {{ $report->division ?: '—' }}

                                    @if ($report->district)
                                        <p class="text-xs text-slate-500">
                                            {{ $report->district }}
                                        </p>
                                    @endif

                                </td>

                                {{-- Report status --}}
                                <td class="px-4 py-4">

                                    <span class="inline-block rounded-full
                                                 border px-3 py-1 text-xs
                                                 font-semibold
                                                 {{ $report->status?->badgeClasses() }}">
                                        {{ $report->status?->label() ?? '—' }}
                                    </span>

                                </td>

                                {{-- Submitted date --}}
                                <td class="whitespace-nowrap px-4 py-4 text-slate-600">
                                    {{ $report->submitted_at?->copy()->timezone('Asia/Dhaka')->format('d M Y') ?? '—' }}
                                </td>

                                {{-- NEW: Review Report button --}}
                                <td class="whitespace-nowrap px-4 py-4">

                                    <a
                                        href="{{ route('admin.reports.show', $report) }}"
                                        class="inline-block rounded-lg
                                               bg-[#07655d] px-4 py-2
                                               text-xs font-bold text-white
                                               transition hover:bg-[#054e48]
                                               focus:outline-none
                                               focus:ring-2 focus:ring-[#07655d]"
                                    >
                                        {{ $reviewLabel }}
                                    </a>

                                </td>

                            </tr>

                        @endforeach

                    </tbody>

                </table>

            </div>

            {{-- Mobile report cards --}}
            <div class="space-y-3 p-4 md:hidden">

                @foreach ($reports as $report)

                    <article class="rounded-xl border border-slate-200 p-4">

                        {{-- Reference --}}
                        <p class="break-all text-xs font-bold text-[#07655d]">
                            {{ $report->reference }}
                        </p>

                        {{-- Title --}}
                        <h3 class="mt-2 break-words font-bold">
                            {{ $report->title }}
                        </h3>

                        {{-- Status --}}
                        <div class="mt-3 flex flex-wrap gap-2">

                            <span class="rounded-full border px-3 py-1
                                         text-xs font-semibold
                                         {{ $report->status?->badgeClasses() }}">
                                {{ $report->status?->label() ?? '—' }}
                            </span>

                        </div>

                        {{-- Location --}}
                        <p class="mt-3 text-xs text-slate-600">

                            {{ $report->division ?: '—' }}

                            @if ($report->district)
                                / {{ $report->district }}
                            @endif

                        </p>

                        {{-- Submitted date --}}
                        <p class="mt-2 text-xs text-slate-500">
                            {{ $report->submitted_at?->copy()->timezone('Asia/Dhaka')->format('d M Y') ?? '—' }}
                        </p>

                        {{-- NEW: Mobile Review Report button --}}
                        <a
                            href="{{ route('admin.reports.show', $report) }}"
                            class="mt-4 inline-block rounded-lg
                                   bg-[#07655d] px-4 py-2
                                   text-sm font-bold text-white
                                   transition hover:bg-[#054e48]"
                        >
                            {{ $reviewLabel }}
                        </a>

                    </article>

                @endforeach

            </div>

            {{-- Pagination --}}
            <div class="border-t border-slate-200 px-5 py-5">

                <p class="mb-3 text-sm text-slate-500">
                    {{ __('admin.queue.showing', [
                        'from' => $reports->firstItem(),
                        'to' => $reports->lastItem(),
                        'total' => $reports->total(),
                    ]) }}
                </p>

                {{ $reports->links() }}

            </div>

        @endif

    </section>

</div>

@endsection
