@extends('layouts.site')
@use('App\Support\TrustDisplay')

@section('title', $institution->name.' — '.__('trust.profile.score'))

@section('content')

@include('trust.partials.subnav')

<section class="mx-auto max-w-5xl space-y-6 px-5 py-10">

    <a href="{{ route('trust.institutions.index') }}" class="text-sm font-bold text-[#07655d] hover:underline">
        ← {{ __('trust.profile.back') }}
    </a>

    {{-- Header --}}
    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm md:p-8">
        <div class="flex flex-col gap-6 md:flex-row md:items-start md:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-[#07655d]">
                    {{ TrustDisplay::category($institution->category->value) }}
                </p>
                <h1 class="mt-2 text-3xl font-extrabold">{{ $institution->name }}</h1>
                <p class="mt-2 text-slate-600">
                    {{ __('trust.profile.location') }}:
                    {{ TrustDisplay::district($institution->district) }}, {{ TrustDisplay::division($institution->division) }}
                </p>
                @if ($institution->description)
                    <p class="mt-4 max-w-2xl text-sm leading-7 text-slate-600">{{ $institution->description }}</p>
                @endif
            </div>

            <div class="shrink-0 text-left md:text-right">
                <p class="mb-2 text-sm font-semibold text-slate-500">{{ __('trust.profile.score') }}</p>
                @include('trust.partials.score-badge', ['trust' => $trust, 'size' => 'lg'])
            </div>
        </div>

        @if ($trust['status'] !== 'scored')
            <p class="mt-6 rounded-xl bg-slate-50 p-4 text-sm leading-7 text-slate-700" data-testid="insufficient-notice">
                @if ($trust['status'] === 'insufficient_data')
                    {{ __('trust.status_help.insufficient_data', [
                        'count' => TrustDisplay::number($trust['eligible_case_count']),
                        'minimum' => TrustDisplay::number($trust['minimum_eligible_cases']),
                        'needed' => TrustDisplay::number($trust['cases_needed']),
                    ]) }}
                @else
                    {{ __('trust.status_help.no_data') }}
                @endif
            </p>
        @endif
    </div>

    <div class="grid gap-6 md:grid-cols-2">

        {{-- Outcome breakdown --}}
        <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-lg font-extrabold">{{ __('trust.profile.breakdown') }}</h2>
            <p class="mt-1 text-sm text-slate-500">
                {{ __('trust.profile.eligible_cases') }}: <strong>{{ TrustDisplay::number($trust['eligible_case_count']) }}</strong>
            </p>
            @php $max = max(1, $trust['eligible_case_count']); @endphp
            <div class="mt-5 space-y-3">
                @foreach (['resolved' => 'bg-emerald-600', 'partially_resolved' => 'bg-amber-500', 'unresolved' => 'bg-rose-500'] as $key => $colour)
                    @include('trust.partials.bar', [
                        'label' => __('trust.outcomes.'.$key),
                        'value' => $trust['breakdown'][$key],
                        'max' => $max,
                        'text' => TrustDisplay::number($trust['breakdown'][$key]),
                        'colour' => $colour,
                    ])
                @endforeach
            </div>
        </div>

        {{-- Components and response time --}}
        <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-lg font-extrabold">{{ __('trust.profile.components') }}</h2>

            @if ($trust['components'])
                <div class="mt-5 space-y-3">
                    @include('trust.partials.bar', [
                        'label' => __('trust.profile.outcome_component'),
                        'value' => $trust['components']['outcome_score'],
                        'max' => 100,
                        'text' => TrustDisplay::number($trust['components']['outcome_score'], 1),
                    ])
                    @include('trust.partials.bar', [
                        'label' => __('trust.profile.response_component'),
                        'value' => $trust['components']['responsiveness_score'],
                        'max' => 100,
                        'text' => TrustDisplay::number($trust['components']['responsiveness_score'], 1),
                        'colour' => 'bg-sky-600',
                    ])
                </div>
                <p class="mt-3 text-xs text-slate-500">
                    {{ __('trust.profile.outcome_component') }}: {{ __('trust.profile.weight', ['weight' => TrustDisplay::number($trust['components']['outcome_weight'] * 100)]) }} ·
                    {{ __('trust.profile.response_component') }}: {{ __('trust.profile.weight', ['weight' => TrustDisplay::number($trust['components']['responsiveness_weight'] * 100)]) }}
                </p>
            @else
                <p class="mt-4 text-sm text-slate-500">{{ __('trust.status.'.$trust['status']) }}</p>
            @endif

            <div class="mt-6 border-t border-slate-100 pt-4 text-sm">
                <p class="font-semibold text-slate-700">{{ __('trust.profile.avg_response') }}</p>
                @if ($trust['response']['sample_count'] > 0)
                    <p class="mt-1 text-2xl font-extrabold">
                        {{ __('trust.profile.days', ['days' => TrustDisplay::number($trust['response']['average_days'], 1)]) }}
                    </p>
                    <p class="text-xs text-slate-500">
                        {{ __('trust.profile.response_samples', ['count' => TrustDisplay::number($trust['response']['sample_count'])]) }}
                    </p>
                @else
                    <p class="mt-1 text-slate-500">{{ __('trust.profile.no_response_data') }}</p>
                @endif
            </div>
        </div>
    </div>

    {{-- Calculation details --}}
    <div class="rounded-3xl border border-slate-200 bg-white p-6 text-sm shadow-sm">
        <dl class="grid gap-4 sm:grid-cols-2">
            <div>
                <dt class="font-semibold text-slate-500">{{ __('trust.profile.last_calculated') }}</dt>
                <dd class="mt-1 font-bold">
                    {{ $trust['calculated_at']
                        ? \Illuminate\Support\Carbon::parse($trust['calculated_at'])->timezone('Asia/Dhaka')->format('d M Y, h:i A')
                        : __('trust.profile.never') }}
                </dd>
            </div>
            <div>
                <dt class="font-semibold text-slate-500">{{ __('trust.profile.version') }}</dt>
                <dd class="mt-1 font-bold">{{ $trust['calculation_version'] }}</dd>
            </div>
        </dl>
    </div>

    {{-- Limitations --}}
    <div class="rounded-3xl border border-amber-200 bg-amber-50 p-6 text-sm leading-7 text-amber-900">
        <h2 class="font-extrabold">{{ __('trust.profile.limitations') }}</h2>
        <ul class="mt-2 list-disc space-y-1 pl-5">
            @foreach (__('trust.methodology.limitations') as $line)
                <li>{{ $line }}</li>
            @endforeach
        </ul>
        <a href="{{ route('trust.methodology') }}" class="mt-3 inline-block font-bold underline">
            {{ __('trust.dashboard.methodology') }} →
        </a>
    </div>

</section>
@endsection
