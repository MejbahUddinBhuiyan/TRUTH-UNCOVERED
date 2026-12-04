@extends('layouts.site')
@use('App\Support\TrustDisplay')

@section('title', __('trust.methodology.heading').' — Truth Uncovered')

@section('content')

@include('trust.partials.hero', [
    'eyebrow' => __('trust.dashboard.eyebrow'),
    'heading' => __('trust.methodology.heading'),
    'description' => __('trust.methodology.summary'),
])

@include('trust.partials.subnav')

@php
    $o = $policy['outcome'];
    $r = $policy['responsiveness'];
    $w = $policy['weights'];
    $n = TrustDisplay::class;
@endphp

<section class="mx-auto max-w-5xl space-y-6 px-5 py-10">

    @include('trust.partials.notice')

    {{-- Formula --}}
    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-extrabold">Formula · {{ $policy['version'] }}</h2>
        <div class="mt-4 space-y-2 overflow-x-auto rounded-xl bg-[#0c2b37] p-5 font-mono text-sm leading-7 text-emerald-100">
            <p>OutcomeScore&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;= ({{ $o['prior_weight'] }} × {{ $o['prior_mean'] }} + Σ outcome points) / ({{ $o['prior_weight'] }} + n)</p>
            <p>ResponsivenessScore = ({{ $r['prior_weight'] }} × {{ $r['prior_mean'] }} + Σ response points) / ({{ $r['prior_weight'] }} + n<sub>r</sub>)</p>
            <p>TrustScore&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;= {{ $w['outcome'] }} × OutcomeScore + {{ $w['responsiveness'] }} × ResponsivenessScore</p>
        </div>
        <p class="mt-3 text-xs text-slate-500">
            n = eligible verified cases · n<sub>r</sub> = eligible cases with a recorded response time
        </p>
    </div>

    <div class="grid gap-6 md:grid-cols-2">
        {{-- Parameters --}}
        <div class="rounded-3xl border border-slate-200 bg-white p-6 text-sm shadow-sm">
            <h2 class="text-lg font-extrabold">{{ __('trust.methodology.parameters') }}</h2>
            <dl class="mt-4 space-y-3">
                <div>
                    <dt class="font-semibold text-slate-500">{{ __('trust.methodology.outcome_points') }}</dt>
                    <dd class="mt-1">
                        @foreach ($o['points'] as $key => $points)
                            <span class="mr-2 inline-block rounded-lg bg-slate-100 px-2 py-1 font-bold">
                                {{ __('trust.outcomes.'.$key) }}: {{ $n::number($points) }}
                            </span>
                        @endforeach
                    </dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="font-semibold text-slate-500">{{ __('trust.methodology.prior') }}</dt>
                    <dd class="font-bold">{{ $n::number($o['prior_mean']) }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="font-semibold text-slate-500">{{ __('trust.methodology.prior_weight') }}</dt>
                    <dd class="font-bold">{{ $n::number($o['prior_weight']) }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="font-semibold text-slate-500">{{ __('trust.methodology.minimum') }}</dt>
                    <dd class="font-bold">{{ $n::number($policy['minimum_eligible_cases']) }}</dd>
                </div>
                <div>
                    <dd class="rounded-lg bg-sky-50 p-3 text-sky-900">
                        {{ __('trust.methodology.response_rule', ['full' => $n::number($r['full_marks_days']), 'zero' => $n::number($r['zero_marks_days'])]) }}
                    </dd>
                </div>
            </dl>
        </div>

        {{-- Eligibility --}}
        <div class="rounded-3xl border border-slate-200 bg-white p-6 text-sm shadow-sm">
            <h2 class="text-lg font-extrabold">{{ __('trust.status.scored') }} ✓</h2>
            <ul class="mt-4 list-disc space-y-2 pl-5 leading-7 text-slate-700">
                @foreach (__('trust.methodology.eligibility') as $line)
                    <li>{{ $line }}</li>
                @endforeach
            </ul>
        </div>
    </div>

    {{-- Worked example (computed live by the real calculator) --}}
    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm" data-testid="worked-example">
        <h2 class="text-lg font-extrabold">{{ __('trust.methodology.worked_example') }}</h2>
        <p class="mt-2 text-sm text-slate-600">{{ __('trust.methodology.example_text') }}</p>

        @php
            $sumO = 4 * $o['points']['resolved'] + $o['points']['partially_resolved'] + $o['points']['unresolved'];
            $p5 = $calculator->responsePoints(5);
            $p30 = $calculator->responsePoints(30);
        @endphp

        <div class="mt-4 space-y-2 overflow-x-auto rounded-xl bg-slate-50 p-5 font-mono text-sm leading-7">
            <p>OutcomeScore = ({{ $o['prior_weight'] }}×{{ $o['prior_mean'] }} + 4×{{ $o['points']['resolved'] }} + {{ $o['points']['partially_resolved'] }} + {{ $o['points']['unresolved'] }}) / ({{ $o['prior_weight'] }}+6)
                = {{ $o['prior_weight'] * $o['prior_mean'] + $sumO }} / {{ $o['prior_weight'] + 6 }}
                = <strong>{{ number_format($example->outcomeScore, 2) }}</strong></p>
            <p>Response points: 5 days → {{ number_format($p5, 2) }}, 30 days → {{ number_format($p30, 2) }}</p>
            <p>ResponsivenessScore = ({{ $r['prior_weight'] }}×{{ $r['prior_mean'] }} + {{ number_format($p5 + $p30, 2) }}) / ({{ $r['prior_weight'] }}+2)
                = <strong>{{ number_format($example->responsivenessScore, 2) }}</strong></p>
            <p>TrustScore = {{ $w['outcome'] }}×{{ number_format($example->outcomeScore, 2) }} + {{ $w['responsiveness'] }}×{{ number_format($example->responsivenessScore, 2) }}
                = <strong class="text-[#07655d]">{{ number_format($example->estimate, 2) }}</strong></p>
            <p>n = 6 ≥ {{ $policy['minimum_eligible_cases'] }} → {{ __('trust.status.'.$example->status->value) }}</p>
        </div>
    </div>

    {{-- Limitations --}}
    <div class="rounded-3xl border border-amber-200 bg-amber-50 p-6 text-sm leading-7 text-amber-900">
        <h2 class="font-extrabold">{{ __('trust.profile.limitations') }}</h2>
        <ul class="mt-2 list-disc space-y-1 pl-5">
            @foreach (__('trust.methodology.limitations') as $line)
                <li>{{ $line }}</li>
            @endforeach
        </ul>
    </div>

</section>
@endsection
