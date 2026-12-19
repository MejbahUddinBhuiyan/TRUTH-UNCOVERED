@extends('layouts.site')
@use('App\Enums\ReportCategory')
@use('App\Support\Bangladesh')
@use('App\Support\TrustDisplay')

@section('title', __('analytics.title').' — Truth Uncovered')

@section('content')
@php
    $config = [
        'endpoint' => url('/api/v1/public/analytics/incidents'),
        'calculatorEndpoint' => url('/api/v1/public/analytics/bribe-average'),
        'summaryEndpoint' => url('/api/v1/public/analytics/summary'),
        'locale' => app()->getLocale(),
        'messages' => __('analytics'),
        'divisions' => config('bangladesh.divisions'),
        'divisionNames' => collect(Bangladesh::divisions())->mapWithKeys(fn ($division) => [$division => TrustDisplay::division($division)])->all(),
        'districtNames' => collect(Bangladesh::districts())->mapWithKeys(fn ($district) => [$district => TrustDisplay::district($district)])->all(),
        'categoryNames' => __('report_making.categories'),
    ];
@endphp

<div data-analytics-page>
    <section class="bg-gradient-to-br from-[#f1f8f4] to-[#e3f0e9] py-10 sm:py-14" aria-labelledby="analytics-heading">
        <div class="mx-auto max-w-7xl px-5">
            <h1 id="analytics-heading" class="text-3xl font-extrabold leading-normal sm:text-4xl">{{ __('analytics.heading') }}</h1>
            <p class="mt-4 max-w-3xl leading-8 text-slate-600">{{ __('analytics.description') }}</p>
            <p class="mt-4 max-w-3xl text-sm leading-7 text-slate-600">{{ __('analytics.publication_notice') }}</p>
        </div>

    </section>

    <section class="mx-auto max-w-7xl space-y-6 px-5 py-8 sm:py-10" aria-label="{{ __('analytics.title') }}">
        <form data-analytics-filters method="GET" action="{{ route('analytics.index') }}" class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7" aria-labelledby="analytics-filter-heading">
            <h2 id="analytics-filter-heading" class="text-xl font-extrabold">{{ __('analytics.filters') }}</h2>
            <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <label for="analytics-division">{{ __('analytics.division') }}</label>
                    <select id="analytics-division" name="division">
                        <option value="">{{ __('analytics.all_divisions') }}</option>
                        @foreach (Bangladesh::divisions() as $division)
                            <option value="{{ $division }}">{{ TrustDisplay::division($division) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="analytics-district">{{ __('analytics.district') }}</label>
                    <select id="analytics-district" name="district">
                        <option value="">{{ __('analytics.all_districts') }}</option>
                        @foreach (Bangladesh::districts() as $district)
                            <option value="{{ $district }}">{{ TrustDisplay::district($district) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="analytics-category">{{ __('analytics.category') }}</label>
                    <select id="analytics-category" name="category">
                        <option value="">{{ __('analytics.all_categories') }}</option>
                        @foreach (ReportCategory::cases() as $category)
                            <option value="{{ $category->value }}">{{ $category->label() }}</option>
                        @endforeach
                    </select>
                </div>
                @foreach (['start_date', 'end_date'] as $date)
                    <div>
                        <label for="analytics-{{ $date }}">{{ __('analytics.'.$date) }}</label>
                        <input id="analytics-{{ $date }}" type="date" name="{{ $date }}">
                    </div>
                @endforeach
            </div>
            <div class="mt-5 flex flex-wrap gap-3">
                <button type="submit" class="rounded-xl bg-[#07655d] px-5 py-3 font-bold text-white hover:bg-[#054f49]">{{ __('analytics.apply') }}</button>
                <button data-analytics-clear type="button" class="rounded-xl border border-slate-300 px-5 py-3 font-bold hover:bg-slate-50">{{ __('analytics.clear') }}</button>
            </div>
            <p data-analytics-filter-status role="status" aria-live="polite" aria-atomic="true" class="mt-4 text-sm leading-7 text-slate-600"></p>
        </form>

        <section id="bribe-calculator" data-bribe-calculator aria-busy="true" aria-labelledby="bribe-calculator-heading" aria-describedby="bribe-calculator-disclaimer bribe-calculator-privacy" class="min-w-0 rounded-3xl border border-emerald-200 bg-white p-5 shadow-sm sm:p-8">
            <h2 id="bribe-calculator-heading" class="text-2xl font-extrabold leading-normal">{{ __('analytics.calculator_heading') }}</h2>
            <p class="mt-2 max-w-3xl text-sm leading-7 text-slate-600">{{ __('analytics.calculator_description') }}</p>
            <p id="bribe-calculator-disclaimer" class="mt-4 rounded-xl bg-amber-50 px-4 py-3 text-sm font-bold leading-7 text-amber-900">{{ __('analytics.calculator_disclaimer') }}</p>
            <dl class="mt-6 grid min-w-0 gap-6 lg:grid-cols-[2fr_1fr]">
                <div class="min-w-0">
                    <dt class="text-sm font-semibold text-slate-600">{{ __('analytics.calculator_average') }}</dt>
                    <dd class="mt-2 leading-normal text-[#07655d]">
                        <span data-bribe-average class="block text-2xl font-extrabold tabular-nums sm:text-4xl lg:text-5xl"></span>
                        <span data-bribe-currency hidden class="text-base font-bold">{{ __('analytics.calculator_currency') }}</span>
                    </dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-sm font-semibold text-slate-600">{{ __('analytics.calculator_sample') }}</dt>
                    <dd data-bribe-sample class="mt-2 text-3xl font-extrabold leading-normal tabular-nums text-[#102f3a]"></dd>
                </div>
            </dl>
            <p data-bribe-status role="status" aria-live="polite" aria-atomic="true" class="mt-4 text-sm leading-7 text-slate-600">{{ __('analytics.calculator_loading') }}</p>
            <button data-bribe-retry type="button" hidden class="mt-3 rounded-xl border border-[#07655d] px-4 py-2 font-bold text-[#07655d]">{{ __('analytics.calculator_retry') }}</button>
            <div class="mt-6 border-t border-slate-200 pt-5">
                <h3 class="text-sm font-bold">{{ __('analytics.calculator_context') }}</h3>
                <dl data-bribe-context class="analytics-filter-context mt-3 grid min-w-0 gap-3 sm:grid-cols-2 lg:grid-cols-3"></dl>
            </div>
            <p id="bribe-calculator-privacy" class="mt-5 text-sm leading-7 text-slate-600">{{ __('analytics.calculator_privacy') }}</p>
        </section>

        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm leading-7" id="analytics-privacy">
            <p>{{ __('analytics.privacy') }}</p>
            <p class="mt-2 text-slate-600">{{ __('analytics.coverage') }}</p>
        </div>
        <noscript><p class="rounded-xl border border-amber-200 bg-white p-4">{{ __('analytics.no_script') }}</p></noscript>

        <div class="flex flex-wrap items-center gap-3">
            <p data-analytics-status role="status" aria-live="polite" aria-atomic="true" class="text-sm font-semibold leading-7 text-slate-600">{{ __('analytics.loading') }}</p>
            <button data-analytics-retry type="button" hidden class="rounded-xl border border-[#07655d] px-4 py-2 font-bold text-[#07655d]">{{ __('analytics.retry') }}</button>
        </div>

        <div data-analytics-results aria-busy="true" aria-describedby="analytics-privacy" class="space-y-6">
            <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="analytics-total-heading">
                <h2 id="analytics-total-heading" class="text-lg font-bold text-slate-600">{{ __('analytics.total') }}</h2>
                <p data-analytics-total class="mt-3 text-4xl font-extrabold leading-normal text-[#07655d]"></p>
                <p data-analytics-total-message class="mt-2 text-sm leading-7 text-slate-600">{{ __('analytics.loading') }}</p>
            </section>
            <p data-analytics-shared-message hidden class="rounded-2xl bg-slate-50 px-5 py-4 leading-7 text-slate-600"></p>
            <div class="grid min-w-0 items-start gap-6 lg:grid-cols-2">
                @foreach (['by_category', 'by_division', 'by_district', 'by_month'] as $series)
                    <section data-analytics-series="{{ $series }}" class="min-w-0 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6" aria-labelledby="analytics-{{ $series }}">
                        <h2 id="analytics-{{ $series }}" class="text-xl font-extrabold leading-normal">{{ __('analytics.'.$series) }}</h2>
                        <p data-analytics-message class="mt-4 text-sm leading-7 text-slate-600">{{ __('analytics.loading') }}</p>
                        <dl data-analytics-rows hidden @if ($series !== 'by_category') tabindex="0" @endif class="analytics-bars mt-5 space-y-5 {{ $series !== 'by_category' ? 'analytics-bars-scroll' : '' }}" aria-label="{{ __('analytics.'.$series) }}"></dl>
                    </section>
                @endforeach
            </div>
        </div>
        <section data-ai-summary aria-busy="false" aria-labelledby="analytics-ai-heading" aria-describedby="analytics-ai-description analytics-ai-notice" class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8">
            <h2 id="analytics-ai-heading" class="text-xl font-extrabold leading-normal">{{ __('analytics.ai_heading') }}</h2>
            <p id="analytics-ai-description" class="mt-2 text-sm leading-7 text-slate-600">{{ __('analytics.ai_description') }}</p>
            <button data-ai-generate type="button" class="mt-4 rounded-xl bg-[#07655d] px-5 py-3 font-bold text-white hover:bg-[#054f49] disabled:cursor-wait disabled:opacity-60">{{ __('analytics.ai_generate') }}</button>
            <p data-ai-status role="status" aria-live="polite" aria-atomic="true" class="mt-3 text-sm leading-7 text-slate-600">{{ __('analytics.ai_ready') }}</p>
            <p data-ai-text hidden class="mt-4 whitespace-pre-line rounded-2xl bg-[#f5f9f6] p-5 leading-8"></p>
            <p id="analytics-ai-notice" class="mt-3 text-sm leading-7 text-slate-600">{{ __('analytics.ai_notice') }}</p>
        </section>
    </section>
</div>
<script type="application/json" id="analytics-config">@json($config)</script>
@endsection
