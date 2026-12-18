
@extends('layouts.admin')

@section('title', __('admin.review.page_title').' — Truth Uncovered')

@section('content')
@php
    $bn = app()->getLocale() === 'bn';

    $t = $bn ? [
        'back' => 'রিপোর্ট তালিকায় ফিরুন',
        'heading' => 'রিপোর্ট পর্যালোচনা',
        'private' => 'শুধুমাত্র অ্যাডমিনের জন্য',
        'reference' => 'রেফারেন্স',
        'category' => 'বিভাগ',
        'institution' => 'প্রতিষ্ঠান',
        'incident_date' => 'ঘটনার তারিখ',
        'submitted_at' => 'জমার তারিখ',
        'location' => 'অবস্থান',
        'description' => 'ঘটনার বিবরণ',
        'evidence' => 'সংযুক্ত প্রমাণ',
        'evidence_text' => 'সংরক্ষিত প্রমাণ নিরাপদভাবে পর্যালোচনা করুন।',
        'open_evidence' => 'প্রমাণ দেখুন',
        'history' => 'অবস্থার ইতিহাস',
        'history_empty' => 'কোনো ইতিহাস পাওয়া যায়নি।',
        'note' => 'নোট',
        'reviewer' => 'পরিবর্তন করেছেন',
    ] : [
        'back' => 'Back to Report Queue',
        'heading' => 'Review Report',
        'private' => 'Administrator Only',
        'reference' => 'Reference',
        'category' => 'Category',
        'institution' => 'Institution',
        'incident_date' => 'Incident Date',
        'submitted_at' => 'Submitted At',
        'location' => 'Location',
        'description' => 'Incident Description',
        'evidence' => 'Attached Evidence',
        'evidence_text' => 'Inspect submitted attachments securely.',
        'open_evidence' => 'Open Evidence Vault',
        'history' => 'Status History',
        'history_empty' => 'No status history is available.',
        'note' => 'Note',
        'reviewer' => 'Changed by',
    ];

    $location = collect([
        $report->division,
        $report->district,
        $report->upazila_or_location,
    ])->filter()->implode(', ');

@endphp

<div data-case-admin-page data-case-login-url="{{ route('login') }}" class="space-y-6">

    {{-- Navigation --}}
    <a href="{{ route('admin.reports.index') }}"
       class="inline-block text-sm font-bold text-[#07655d] hover:underline">
        &larr; {{ $t['back'] }}
    </a>

    {{-- Success message --}}
    @if (session('success'))
        <div role="status"
             class="rounded-xl border border-emerald-200
                    bg-emerald-50 px-5 py-4 text-sm
                    font-semibold text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    {{-- Validation messages --}}
    @if ($errors->any())
        <div role="alert"
             class="rounded-xl border border-red-200
                    bg-red-50 px-5 py-4 text-sm text-red-800">

            <ul class="list-disc space-y-1 pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>

        </div>
    @endif

    {{-- Multi-Admin Verification: section navigation --}}
    @include('admin.reports.partials._workflow_nav')

    {{-- Report information --}}
    <section class="rounded-2xl border border-slate-200
                    bg-white p-6 shadow-sm">

        <div class="flex flex-wrap items-start justify-between gap-4">

            <div>
                <p class="text-xs font-bold uppercase
                          tracking-wide text-[#07655d]">
                    {{ $t['private'] }}
                </p>

                <h1 class="mt-2 text-2xl font-extrabold sm:text-3xl">
                    {{ $t['heading'] }}
                </h1>
            </div>

            <span class="rounded-full border px-3 py-2 text-xs
                         font-bold {{ $report->status?->badgeClasses() }}">
                {{ $report->status?->label() ?? '—' }}
            </span>
        </div>

        <h2 class="mt-6 break-words text-xl font-bold">
            {{ $report->title }}
        </h2>

        <div class="mt-6 grid gap-5 sm:grid-cols-2 xl:grid-cols-3">

            <div>
                <p class="text-xs text-slate-500">
                    {{ $t['reference'] }}
                </p>
                <p class="mt-1 break-all font-semibold">
                    {{ $report->reference }}
                </p>
            </div>

            <div>
                <p class="text-xs text-slate-500">
                    {{ $t['category'] }}
                </p>
                <p class="mt-1 font-semibold">
                    {{ $report->category?->label() ?? '—' }}
                </p>
            </div>

            <div>
                <p class="text-xs text-slate-500">
                    {{ $t['institution'] }}
                </p>
                <p class="mt-1 font-semibold">
                    {{ $report->institution?->name
                        ?? $report->institution_name
                        ?? '—' }}
                </p>
            </div>

            <div>
                <p class="text-xs text-slate-500">
                    {{ $t['incident_date'] }}
                </p>
                <p class="mt-1 font-semibold">
                    {{ $report->incident_date?->format('d M Y') ?? '—' }}
                </p>
            </div>

            <div>
                <p class="text-xs text-slate-500">
                    {{ $t['submitted_at'] }}
                </p>
                <p class="mt-1 font-semibold">
                    {{ $report->submitted_at?->copy()->timezone('Asia/Dhaka')->format('d M Y, h:i A') ?? '—' }}
                </p>
            </div>

            <div>
                <p class="text-xs text-slate-500">
                    {{ $t['location'] }}
                </p>
                <p class="mt-1 font-semibold">
                    {{ $location ?: '—' }}
                </p>
            </div>

        </div>
    </section>

    @if (isset($case))
        @include('admin.reports.partials._case-tracking')
    @endif

    {{-- Description and evidence --}}
    <div class="grid gap-6 xl:grid-cols-3">

        <section class="rounded-2xl border border-slate-200
                        bg-white p-6 shadow-sm xl:col-span-2">

            <h2 class="text-xl font-extrabold">
                {{ $t['description'] }}
            </h2>

            <p class="mt-4 whitespace-pre-line break-words
                      text-sm leading-7 text-slate-700">{{ $report->description ?: '—' }}</p>
        </section>

        <section class="rounded-2xl border border-slate-200
                        bg-white p-6 shadow-sm">

            <h2 class="text-xl font-extrabold">
                {{ $t['evidence'] }}
            </h2>

            <p class="mt-3 text-sm leading-6 text-slate-600">
                {{ $t['evidence_text'] }}
            </p>

            <a href="{{ route('evidence.index', $report) }}"
               class="mt-5 inline-block rounded-xl bg-[#07655d]
                      px-5 py-3 text-sm font-bold text-white
                      hover:bg-[#054e48]">
                {{ $t['open_evidence'] }}
            </a>
        </section>
    </div>

    {{-- Multi-Admin Verification: evidence requests, organization assignment, decisions, audit --}}
    @include('admin.reports.partials._multi_admin_workflow')

    {{-- Impact Stories: documented outcome --}}
    @include('admin.reports.partials._documented_outcome')

    {{-- Administrator Verification Form --}}
    <section id="verification-decision" class="rounded-2xl border border-slate-200
                    bg-white p-6 shadow-sm">

        <h2 class="text-xl font-extrabold">
            {{ __('admin.review.heading') }}
        </h2>

        <p class="mt-2 text-sm text-slate-600">
            {{ __('admin.review.description') }}
        </p>

        <p class="mt-3 text-sm font-semibold">
            {{ __('admin.review.current_status') }}: {{ $report->status->label() }}
        </p>
        <p class="mt-3 rounded-xl bg-slate-50 p-4 text-sm leading-6 text-slate-600">
            {{ __('admin.review.disclaimer') }}
        </p>

        @if (count($reviewOptions) > 0)

            <form data-admin-action method="POST"
                  action="{{ route('admin.reports.status', $report) }}"
                  class="mt-6 space-y-5">

                @csrf
                <input type="hidden" name="review_revision" value="{{ $reviewRevision }}">

                {{-- Verification decision --}}
                <div>
                    <label for="status"
                           class="mb-2 block text-sm font-semibold">
                        {{ __('admin.review.decision') }}
                    </label>

                    <select id="status"
                            name="status"
                            required
                            aria-invalid="{{ $errors->has('status') ? 'true' : 'false' }}"
                            @if ($errors->has('status')) aria-describedby="status-error" @endif
                            class="w-full rounded-xl border
                                   border-slate-300 bg-white
                                   px-4 py-3 text-sm
                                   focus:border-[#07655d]
                                   focus:outline-none">

                        <option value="">
                            {{ __('admin.review.placeholder') }}
                        </option>

                        @foreach ($reviewOptions as $option)
                            <option value="{{ $option->value }}"
                                    @selected(old('status') === $option->value)>
                                {{ match ($option) {
                                    \App\Enums\ReportStatus::UnderReview => __('admin.review.'.($report->status === \App\Enums\ReportStatus::NeedsInfo ? 'resume_review' : 'start_review')),
                                    \App\Enums\ReportStatus::Verified => __('admin.review.verify'),
                                    \App\Enums\ReportStatus::NeedsInfo => __('admin.review.request_info'),
                                    \App\Enums\ReportStatus::Rejected => __('admin.review.reject'),
                                    default => $option->label(),
                                } }}
                            </option>
                        @endforeach

                    </select>
                    @error('status')
                        <p id="status-error" class="mt-2 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Mandatory review reason --}}
                <div>
                    <label for="note"
                           class="mb-2 block text-sm font-semibold">
                        {{ __('admin.review.note') }}
                    </label>

                    <textarea
                        id="note"
                        name="note"
                        rows="4"
                        minlength="10"
                        maxlength="2000"
                        required
                        aria-invalid="{{ $errors->has('note') ? 'true' : 'false' }}"
                        aria-describedby="note-help{{ $errors->has('note') ? ' note-error' : '' }}"
                        placeholder="{{ __('admin.review.note_placeholder') }}"
                        class="w-full rounded-xl border
                               border-slate-300 bg-white
                               px-4 py-3 text-sm
                               focus:border-[#07655d]
                               focus:outline-none"
                    >{{ is_string(old('note')) ? old('note') : '' }}</textarea>

                    <p id="note-help" class="mt-2 text-xs text-slate-500">
                        {{ __('admin.review.note_help') }}
                    </p>
                    @error('note')
                        <p id="note-error" class="mt-2 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Structured decision details (Multi-Admin Verification) --}}
                @include('admin.reports.partials._decision_fields')

                <button type="submit"
                        class="rounded-xl bg-[#07655d]
                               px-6 py-3 text-sm font-bold
                               text-white transition
                               hover:bg-[#054e48]">
                    {{ __('admin.review.submit') }}
                </button>

            </form>

        @else

            <p class="mt-5 rounded-xl bg-slate-50
                      px-5 py-4 text-sm text-slate-600">
                {{ __('admin.review.no_actions') }}
            </p>

        @endif

    </section>

    @if (! isset($case) && in_array($report->status, [\App\Enums\ReportStatus::Verified, \App\Enums\ReportStatus::ActionTaken, \App\Enums\ReportStatus::Closed], true))
        @include('admin.reports._lifecycle')
    @endif

    {{-- Status history --}}
    <details class="group rounded-2xl border border-slate-200
                    bg-white p-6 shadow-sm">

        <summary class="flex min-h-11 cursor-pointer items-center justify-between gap-3 text-xl font-extrabold focus:outline-none focus:ring-2 focus:ring-[#07655d]">
            <span>{{ $t['history'] }}</span>
            <svg aria-hidden="true" class="h-5 w-5 shrink-0 group-open:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>
        </summary>

        <div class="mt-5 space-y-4">

            @forelse ($report->statusHistories as $history)

                <article class="rounded-xl border
                                border-slate-200 p-4">

                    <p class="text-sm font-semibold">
                        {{ $history->from_status?->label() ?? '—' }}
                        &rarr;
                        {{ $history->to_status?->label() ?? '—' }}
                    </p>

                    <p class="mt-2 text-xs text-slate-500">
                        {{ $history->created_at?->copy()->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}

                        @if ($history->actor)
                            &middot;
                            {{ $t['reviewer'] }}:
                            {{ $history->actor->name }}
                        @endif
                    </p>

                    @if ($history->note)
                        <p class="mt-3 whitespace-pre-line
                                  break-words text-sm text-slate-700">
                            <strong>{{ $t['note'] }}:</strong>
                            {{ $history->note }}
                        </p>
                    @endif

                </article>

            @empty

                <p class="text-sm text-slate-500">
                    {{ $t['history_empty'] }}
                </p>

            @endforelse

        </div>
    </details>

</div>
@endsection
