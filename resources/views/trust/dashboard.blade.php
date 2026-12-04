@extends('layouts.site')
@use('App\Support\TrustDisplay')

@section('title', __('trust.dashboard.eyebrow').' — Truth Uncovered')

@section('content')

@include('trust.partials.hero', [
    'eyebrow' => __('trust.dashboard.eyebrow'),
    'heading' => __('trust.dashboard.heading'),
    'description' => __('trust.dashboard.description'),
])

@include('trust.partials.subnav')

<section class="mx-auto max-w-7xl space-y-8 px-5 py-10">

    @include('trust.partials.notice')

    {{-- Headline figures --}}
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ([
            ['trust.dashboard.stat_institutions', TrustDisplay::number($summary['institutions'])],
            ['trust.dashboard.stat_scored', TrustDisplay::number($summary['scored'])],
            ['trust.dashboard.stat_cases', TrustDisplay::number($summary['eligible_cases'])],
            ['trust.dashboard.stat_average', TrustDisplay::number($summary['average'], 1)],
        ] as [$label, $value])
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-semibold text-slate-500">{{ __($label) }}</p>
                <p class="mt-2 text-3xl font-extrabold text-[#102f3a]">{{ $value }}</p>
            </div>
        @endforeach
    </div>

    <div class="grid gap-6 lg:grid-cols-2">

        {{-- Average by division --}}
        <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-lg font-extrabold">{{ __('trust.dashboard.by_division') }}</h2>
            <p class="mt-1 text-xs text-slate-500">{{ __('trust.dashboard.by_division_help') }}</p>

            <div class="mt-5 space-y-3">
                @foreach ($summary['by_division'] as $row)
                    @include('trust.partials.bar', [
                        'label' => TrustDisplay::division($row['division']),
                        'value' => $row['average'] ?? 0,
                        'max' => 100,
                        'text' => $row['average'] === null
                            ? '—'
                            : TrustDisplay::number($row['average'], 1).' ('.TrustDisplay::number($row['institutions']).')',
                    ])
                @endforeach
            </div>
        </div>

        <div class="space-y-6">

            {{-- Outcome mix --}}
            <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-extrabold">{{ __('trust.dashboard.outcome_mix') }}</h2>
                @php $outcomeMax = max(1, max($summary['outcomes'])); @endphp
                <div class="mt-5 space-y-3">
                    @foreach ([
                        'resolved' => 'bg-emerald-600',
                        'partially_resolved' => 'bg-amber-500',
                        'unresolved' => 'bg-rose-500',
                    ] as $key => $colour)
                        @include('trust.partials.bar', [
                            'label' => __('trust.outcomes.'.$key),
                            'value' => $summary['outcomes'][$key],
                            'max' => $outcomeMax,
                            'text' => TrustDisplay::number($summary['outcomes'][$key]),
                            'colour' => $colour,
                        ])
                    @endforeach
                </div>
            </div>

            {{-- Data coverage --}}
            <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-extrabold">{{ __('trust.dashboard.status_mix') }}</h2>
                @php $statusMax = max(1, $summary['institutions']); @endphp
                <div class="mt-5 space-y-3">
                    @foreach ([
                        'scored' => 'bg-[#07655d]',
                        'insufficient_data' => 'bg-amber-400',
                        'no_data' => 'bg-slate-400',
                    ] as $key => $colour)
                        @include('trust.partials.bar', [
                            'label' => __('trust.status.'.$key),
                            'value' => $summary['status'][$key],
                            'max' => $statusMax,
                            'text' => TrustDisplay::number($summary['status'][$key]),
                            'colour' => $colour,
                        ])
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    {{-- Top published scores --}}
    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-extrabold">{{ __('trust.dashboard.top') }}</h2>
            <a href="{{ route('trust.institutions.index') }}"
               class="rounded-xl bg-[#07655d] px-4 py-2 text-sm font-bold text-white hover:bg-[#054f49]">
                {{ __('trust.dashboard.browse') }}
            </a>
        </div>

        @if ($summary['top']->isEmpty())
            <p class="mt-4 text-sm text-slate-500">{{ __('trust.dashboard.none_yet') }}</p>
        @else
            <ol class="mt-4 divide-y divide-slate-100">
                @foreach ($summary['top'] as $score)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <a href="{{ route('trust.institutions.show', $score->institution) }}"
                           class="font-bold text-[#102f3a] hover:text-[#07655d]">
                            {{ $score->institution->name }}
                            <span class="block text-xs font-normal text-slate-500">
                                {{ TrustDisplay::district($score->institution->district) }},
                                {{ TrustDisplay::division($score->institution->division) }}
                            </span>
                        </a>
                        @include('trust.partials.score-badge', [
                            'trust' => \App\Services\Trust\PublicTrustView::make($score),
                        ])
                    </li>
                @endforeach
            </ol>
        @endif
    </div>

</section>
@endsection
