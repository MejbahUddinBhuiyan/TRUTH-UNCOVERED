@extends('layouts.site')
@use('App\Support\TrustDisplay')

@section('title', __('trust.compare.heading').' — Truth Uncovered')

@section('content')

@include('trust.partials.hero', [
    'eyebrow' => __('trust.dashboard.eyebrow'),
    'heading' => __('trust.compare.heading'),
    'description' => __('trust.compare.description'),
])

@include('trust.partials.subnav')

<section class="mx-auto max-w-7xl space-y-6 px-5 py-10">

    @include('trust.partials.notice')

    <form method="GET" action="{{ route('trust.compare') }}"
          class="grid gap-6 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm lg:grid-cols-2">

        <div>
            <label for="institutions" class="mb-2 block text-sm font-bold">{{ __('trust.compare.pick') }}</label>
            <select id="institutions" name="institutions[]" multiple size="8"
                    class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                @foreach ($choices as $choice)
                    <option value="{{ $choice->uuid }}" @selected(in_array($choice->uuid, $selected, true))>
                        {{ $choice->name }} — {{ TrustDisplay::district($choice->district) }}
                    </option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-slate-500">Ctrl / ⌘ + click</p>
            @error('institutions') <p class="mt-1 text-sm text-rose-700">{{ $message }}</p> @enderror
            @error('institutions.*') <p class="mt-1 text-sm text-rose-700">{{ $message }}</p> @enderror
        </div>

        <div class="space-y-4">
            <p class="text-sm font-bold text-slate-600">{{ __('trust.compare.or_filter') }}</p>
            @include('trust.partials.filters')
        </div>

        <div class="lg:col-span-2">
            <button type="submit" class="rounded-xl bg-[#07655d] px-6 py-3 text-sm font-bold text-white hover:bg-[#054f49]">
                {{ __('trust.compare.submit') }}
            </button>
        </div>
    </form>

    @if ($result === null)
        <p class="text-sm text-slate-500">{{ __('trust.compare.empty') }}</p>
    @else
        <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-lg font-extrabold">{{ __('trust.compare.ranked') }} ({{ TrustDisplay::number(count($result['ranked'])) }})</h2>

            @if (empty($result['ranked']))
                <p class="mt-3 text-sm text-slate-500">{{ __('trust.dashboard.none_yet') }}</p>
            @else
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-slate-200 text-slate-500">
                            <tr>
                                <th class="py-2 pr-3">{{ __('trust.compare.rank') }}</th>
                                <th class="py-2 pr-3">{{ __('trust.admin.name') }}</th>
                                <th class="py-2 pr-3">{{ __('trust.profile.location') }}</th>
                                <th class="py-2 pr-3">{{ __('trust.profile.eligible_cases') }}</th>
                                <th class="py-2 pr-3">{{ __('trust.profile.outcome_component') }}</th>
                                <th class="py-2 pr-3">{{ __('trust.profile.response_component') }}</th>
                                <th class="py-2">{{ __('trust.profile.score') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($result['ranked'] as $row)
                                <tr>
                                    <td class="py-3 pr-3 font-extrabold">#{{ TrustDisplay::number($row['rank']) }}</td>
                                    <td class="py-3 pr-3">
                                        <a href="{{ route('trust.institutions.show', $row['uuid']) }}" class="font-bold hover:text-[#07655d]">{{ $row['name'] }}</a>
                                    </td>
                                    <td class="py-3 pr-3">{{ TrustDisplay::district($row['district']) }}, {{ TrustDisplay::division($row['division']) }}</td>
                                    <td class="py-3 pr-3">{{ TrustDisplay::number($row['trust']['eligible_case_count']) }}</td>
                                    <td class="py-3 pr-3">{{ TrustDisplay::number($row['trust']['components']['outcome_score'], 1) }}</td>
                                    <td class="py-3 pr-3">{{ TrustDisplay::number($row['trust']['components']['responsiveness_score'], 1) }}</td>
                                    <td class="py-3">@include('trust.partials.score-badge', ['trust' => $row['trust']])</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if (! empty($result['excluded']))
            <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-extrabold">{{ __('trust.compare.excluded') }} ({{ TrustDisplay::number(count($result['excluded'])) }})</h2>
                <ul class="mt-4 divide-y divide-slate-100 text-sm">
                    @foreach ($result['excluded'] as $row)
                        <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                            <a href="{{ route('trust.institutions.show', $row['uuid']) }}" class="font-bold hover:text-[#07655d]">{{ $row['name'] }}</a>
                            <span class="rounded-lg bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">
                                {{ __('trust.compare.reasons.'.$row['excluded_reason']) }}
                                · {{ __('trust.list.cases', ['count' => TrustDisplay::number($row['trust']['eligible_case_count'])]) }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    @endif

</section>
@endsection
