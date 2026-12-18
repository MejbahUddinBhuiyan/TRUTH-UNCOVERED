@extends('layouts.site')
@use('App\Support\CasePresentation')
@use('App\Support\TrustDisplay')

@section('title', __('cases.ui.page_title'))

@section('content')
@php
    $exceptionalStatus = in_array($case['report_status'], ['under_review', 'needs_info', 'rejected'], true);
    $currentStage = $case['case_stage'];
    $currentLabel = __('cases.stages.'.$currentStage);
@endphp

<div class="case-workspace" data-case-page data-case-login-url="{{ route('login') }}">
    <section class="border-b border-[#dcece0] bg-gradient-to-br from-[#f1f8f4] to-[#e3f0e9]">
        <div class="mx-auto max-w-6xl px-5 py-8 sm:py-12">
            <a href="{{ route('reports.index') }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg font-bold text-[#07655d] hover:underline">
                @include('cases._icon', ['icon' => 'back'])
                {{ __('cases.ui.back_to_reports') }}
            </a>
            <p class="mt-6 text-sm font-bold uppercase tracking-wider text-[#07655d]">{{ __('cases.ui.eyebrow') }}</p>
            <h1 class="mt-3 break-words text-3xl font-extrabold leading-tight text-[#102f3a] sm:text-4xl">{{ $report->title }}</h1>
            <p class="mt-4 text-lg text-slate-700">
                {{ __('cases.ui.reference') }}:
                <strong class="break-all font-mono text-[#102f3a]">{{ $case['reference'] }}</strong>
            </p>

            <section class="mt-7 rounded-3xl border border-[#bfe2d6] bg-white p-5 sm:p-7" aria-labelledby="case-overview-heading">
                <h2 id="case-overview-heading" class="text-xl font-extrabold text-[#102f3a]">{{ __('cases.ui.overview') }}</h2>
                <p class="mt-2 text-sm text-slate-600">{{ __('cases.ui.local_time') }}</p>
                <dl class="mt-5 grid gap-6 sm:grid-cols-3">
                    <div>
                        <dt class="text-sm font-semibold text-slate-600">{{ __('cases.ui.current_stage') }}</dt>
                        <dd class="mt-2 inline-flex items-center gap-2 rounded-xl border border-[#bfe2d6] bg-[#eff7f2] px-3 py-2 font-bold text-[#07655d]" data-case-current-stage>
                            @include('cases._icon', ['icon' => 'case_stage_changed'])
                            {{ $currentLabel }}
                        </dd>
                        @if ($exceptionalStatus)
                            <dd class="mt-2 font-bold text-slate-800">{{ __('report_making.statuses.'.$case['report_status']) }}</dd>
                        @endif
                    </div>
                    <div>
                        <dt class="text-sm font-semibold text-slate-600">{{ __('cases.ui.submitted_at') }}</dt>
                        <dd class="mt-2 font-semibold leading-7 text-[#102f3a]"><time datetime="{{ $case['submitted_at'] }}">{{ CasePresentation::date($case['submitted_at']) }}</time></dd>
                    </div>
                    <div>
                        <dt class="text-sm font-semibold text-slate-600">{{ __('cases.ui.last_updated') }}</dt>
                        <dd class="mt-2 font-semibold leading-7 text-[#102f3a]"><time datetime="{{ $case['last_updated_at'] }}">{{ CasePresentation::date($case['last_updated_at']) }}</time></dd>
                    </div>
                </dl>
                <a href="{{ route('reports.show', $report) }}" class="mt-5 inline-flex min-h-11 items-center gap-2 rounded-xl border border-slate-300 px-4 py-2 font-bold text-[#102f3a] hover:bg-slate-50">
                    @include('cases._icon', ['icon' => 'case'])
                    {{ __('cases.ui.view_report') }}
                </a>
            </section>
        </div>
    </section>

    <div class="mx-auto max-w-6xl space-y-7 px-5 py-8 sm:py-10">
        @if (session('status'))
            <p class="rounded-2xl border border-emerald-300 bg-emerald-50 p-5 font-semibold leading-7 text-emerald-900" role="status">{{ session('status') }}</p>
        @endif
        @if (session('error'))
            <p class="rounded-2xl border border-rose-300 bg-rose-50 p-5 font-semibold leading-7 text-rose-900" role="alert">{{ session('error') }}</p>
        @endif
        <section class="rounded-3xl border border-[#bfe2d6] bg-[#eff7f2] p-5 sm:p-8" aria-labelledby="case-explanation-heading">
            <h2 id="case-explanation-heading" class="text-xl font-extrabold text-[#102f3a]">{{ __('cases.ui.status_explanation') }}</h2>
            <p class="mt-3 text-lg font-bold text-[#07655d]">{{ $exceptionalStatus ? __('report_making.statuses.'.$case['report_status']) : $currentLabel }}</p>
            <p class="mt-2 max-w-3xl leading-7 text-slate-700" data-case-explanation>{{ CasePresentation::explanation($case) }}</p>
            @if ($exceptionalStatus && filled($reviewExplanation ?? null))
                <p class="mt-4 whitespace-pre-wrap rounded-xl border border-[#bfe2d6] bg-white p-4 leading-7 text-slate-800" data-case-review-explanation>{{ $reviewExplanation }}</p>
            @endif
        </section>

        {{-- Multi-Admin Verification: evidence requests and organization assignment --}}
        @include('reports.partials._case_workflow')

        <section class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8" aria-labelledby="case-progress-heading">
            <h2 id="case-progress-heading" class="text-2xl font-extrabold text-[#102f3a]">{{ __('cases.ui.progress_heading') }}</h2>
            <p class="mt-3 max-w-3xl leading-7 text-slate-600">{{ __('cases.ui.progress_help') }}</p>
            <ol class="mt-7 grid gap-5 lg:grid-cols-5" data-case-progress>
                @foreach (CasePresentation::progress($case) as $step)
                    <li class="relative flex gap-4 rounded-2xl border p-4 lg:flex-col {{ $step['state'] === 'current' ? 'border-[#07655d] bg-[#eff7f2]' : 'border-slate-200 bg-white' }}" data-case-step data-stage="{{ $step['stage'] }}" data-state="{{ $step['state'] }}" @if ($step['state'] === 'current') aria-current="step" @endif>
                        @unless ($loop->last)
                            <span class="absolute left-8 top-full h-5 border-l-2 border-[#cce3d8] lg:left-full lg:top-8 lg:h-0 lg:w-5 lg:border-l-0 lg:border-t-2" aria-hidden="true"></span>
                        @endunless
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full {{ in_array($step['state'], ['completed', 'current'], true) ? 'bg-[#07655d] text-white' : 'border border-slate-300 bg-slate-50 text-slate-600' }}" aria-hidden="true">
                            @if ($step['state'] === 'completed')
                                @include('cases._icon', ['icon' => 'check'])
                            @else
                                {{ TrustDisplay::number($loop->iteration) }}
                            @endif
                        </span>
                        <div class="min-w-0">
                            <h3 class="font-bold leading-6 text-[#102f3a]">{{ __('cases.stages.'.$step['stage']) }}</h3>
                            <p class="mt-2 text-sm font-semibold leading-6 text-slate-600">{{ __('cases.ui.progress_'.$step['state']) }}</p>
                            @if (!empty($step['occurred_at']))
                                <time datetime="{{ $step['occurred_at'] }}" class="mt-2 block text-sm leading-6 text-slate-600">{{ CasePresentation::date($step['occurred_at']) }}</time>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>

        @include('cases._timeline', ['case' => $case])

        <section class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8" aria-labelledby="case-follow-up-heading">
            <h2 id="case-follow-up-heading" class="text-2xl font-extrabold text-[#102f3a]">{{ __('cases.ui.follow_up_heading') }}</h2>
            @if ($case['can_submit_follow_up'])
                <p class="mt-3 max-w-3xl leading-7 text-slate-700">{{ __('cases.ui.follow_up_help') }}</p>
                @if (empty($case['follow_ups']))
                    <p class="mt-3 text-slate-600" data-case-follow-up-empty>{{ __('cases.ui.follow_up_empty') }}</p>
                @endif
                <form method="POST" action="{{ route('reports.follow-ups.store', $report) }}" class="mt-6 space-y-5" data-case-follow-up data-case-follow-up-form>
                    @csrf
                    <input type="hidden" name="idempotency_key" value="{{ is_string(old('idempotency_key')) ? old('idempotency_key') : (string) \Illuminate\Support\Str::uuid() }}">
                    <div>
                        <label for="case-follow-up-content" class="block text-lg font-bold text-[#102f3a]">{{ __('cases.ui.follow_up_label') }}</label>
                        <p id="case-follow-up-help" class="mt-2 leading-7 text-slate-600">{{ __('cases.ui.follow_up_length') }}</p>
                        <textarea id="case-follow-up-content" name="content" rows="7" minlength="10" maxlength="10000" required placeholder="{{ __('cases.ui.follow_up_placeholder') }}" aria-describedby="case-follow-up-help case-follow-up-privacy case-follow-up-error" @error('content') aria-invalid="true" @enderror class="mt-3 block w-full rounded-2xl border border-slate-400 bg-white p-4 text-base leading-7 text-slate-900">{{ is_string(old('content')) ? old('content') : '' }}</textarea>
                        <p id="case-follow-up-error" class="mt-2 font-semibold text-rose-800" data-case-content-error data-case-field-error="content">@error('content') {{ $message }} @enderror</p>
                    </div>
                    <p class="font-semibold text-rose-800" data-case-field-error="idempotency_key">@error('idempotency_key') {{ $message }} @enderror</p>
                    <p id="case-follow-up-privacy" class="rounded-2xl border border-[#bfe2d6] bg-[#eff7f2] p-4 leading-7 text-slate-700">{{ __('cases.ui.follow_up_privacy') }}</p>
                    <p class="rounded-2xl border p-4 font-semibold leading-7" data-case-feedback data-case-form-status role="status" aria-live="polite" tabindex="-1" hidden></p>
                    <div class="flex flex-col gap-3 sm:flex-row">
                        <button type="submit" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-[#07655d] px-5 py-3 text-base font-bold text-white hover:bg-[#054f49] disabled:cursor-wait disabled:opacity-70" data-case-submit data-follow-up-submit>
                            @include('cases._icon', ['icon' => 'follow_up'])
                            <span data-case-submit-label>{{ __('cases.ui.submit_follow_up') }}</span>
                        </button>
                        <a href="{{ route('reports.index') }}" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border border-slate-300 bg-white px-5 py-3 font-bold text-[#102f3a] hover:bg-slate-50">
                            @include('cases._icon', ['icon' => 'back'])
                            {{ __('cases.ui.back_to_reports') }}
                        </a>
                    </div>
                </form>
            @else
                <p class="mt-5 rounded-2xl border border-slate-200 bg-slate-50 p-5 leading-7 text-slate-700" data-case-follow-up-unavailable>{{ in_array($case['report_status'], ['closed', 'rejected'], true) || $currentStage === 'closed' ? __('cases.ui.follow_up_unavailable') : __('cases.ui.follow_up_not_ready') }}</p>
            @endif
        </section>

        <section class="rounded-3xl border border-[#bfe2d6] bg-[#eff7f2] p-5 sm:p-8" aria-labelledby="case-evidence-heading">
            <h2 id="case-evidence-heading" class="text-2xl font-extrabold text-[#102f3a]">{{ __('cases.ui.evidence_heading') }}</h2>
            <p class="mt-3 max-w-3xl leading-7 text-slate-700">{{ __('cases.ui.evidence_help') }}</p>
            <a href="{{ route('evidence.index', $report) }}" class="mt-5 inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-[#07655d] px-5 py-3 font-bold text-white hover:bg-[#054f49]">
                @include('cases._icon', ['icon' => 'evidence'])
                {{ __('cases.ui.view_evidence') }}
            </a>
        </section>
    </div>
</div>
@endsection
