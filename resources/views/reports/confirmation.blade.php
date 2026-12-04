@extends('layouts.site')

@section('title', __('report_making.page_title_confirmation'))

@section('content')

<section class="mx-auto max-w-3xl px-5 py-16">
    <div class="rounded-3xl border border-[#cde3d8] bg-white p-8 shadow-sm sm:p-10">
        <div class="flex h-14 w-14 items-center justify-center rounded-2xl bg-[#e7f4ee] text-[#07655d]">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" class="h-8 w-8" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                <path d="m5 12 5 5L20 7"/>
            </svg>
        </div>

        <p class="mt-6 text-xs font-extrabold uppercase tracking-widest text-[#07655d]">
            {{ __('report_making.confirmation.eyebrow') }}
        </p>

        <h1 class="mt-2 text-3xl font-extrabold text-[#102f3a] sm:text-4xl">
            {{ __('report_making.confirmation.heading') }}
        </h1>

        <p class="mt-3 text-base leading-7 text-slate-600">
            {{ __('report_making.confirmation.lead') }}
        </p>

        <div class="mt-8 rounded-2xl border border-slate-200 bg-[#f6faf7] p-6">
            <p class="text-xs font-bold uppercase tracking-wider text-slate-500">
                {{ __('report_making.confirmation.reference_label') }}
            </p>
            <p class="mt-2 font-mono text-2xl font-extrabold text-[#07655d] sm:text-3xl">
                {{ $report->reference }}
            </p>

            <div class="mt-5 grid gap-4 border-t border-slate-200 pt-5 text-sm sm:grid-cols-2">
                <div>
                    <p class="text-xs text-slate-500">{{ __('report_making.confirmation.status_label') }}</p>
                    <div class="mt-1.5">
                        @include('reports.partials._status-badge', ['status' => $report->status])
                    </div>
                </div>

                <div>
                    <p class="text-xs text-slate-500">{{ __('report_making.confirmation.submitted_at_label') }}</p>
                    <p class="mt-1.5 font-bold text-[#102f3a]">
                        {{ $report->submitted_at?->locale(app()->getLocale())->translatedFormat('d F Y, H:i') }}
                    </p>
                </div>
            </div>
        </div>

        <div class="mt-6 rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm leading-6 text-amber-950">
            <p class="font-bold">{{ __('report_making.confirmation.privacy_title') }}</p>
            <p class="mt-1">{{ __('report_making.confirmation.privacy_body') }}</p>
        </div>

        <div class="mt-8 flex flex-wrap gap-3">
            <a
                href="{{ route('reports.show', $report) }}"
                class="rounded-xl bg-[#07655d] px-6 py-3 text-sm font-bold text-white hover:bg-[#054f49]"
            >
                {{ __('report_making.confirmation.view_report') }}
            </a>

            <a
                href="{{ route('reports.index') }}"
                class="rounded-xl border border-slate-300 bg-white px-6 py-3 text-sm font-bold text-[#102f3a] hover:bg-slate-50"
            >
                {{ __('report_making.confirmation.my_reports') }}
            </a>

            <a
                href="{{ route('reports.create') }}"
                class="rounded-xl border border-slate-200 bg-slate-50 px-5 py-3 text-sm font-bold text-slate-700 hover:bg-slate-100"
            >
                {{ __('report_making.confirmation.create_another') }}
            </a>
        </div>
    </div>
</section>

@endsection
