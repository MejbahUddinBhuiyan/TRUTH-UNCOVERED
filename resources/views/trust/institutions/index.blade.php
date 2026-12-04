@extends('layouts.site')
@use('App\Support\TrustDisplay')
@use('App\Services\Trust\PublicTrustView')

@section('title', __('trust.list.heading').' — Truth Uncovered')

@section('content')

@include('trust.partials.hero', [
    'eyebrow' => __('trust.dashboard.eyebrow'),
    'heading' => __('trust.list.heading'),
])

@include('trust.partials.subnav')

<section class="mx-auto max-w-7xl space-y-6 px-5 py-10">

    @include('trust.partials.notice')

    {{-- Filters --}}
    <form method="GET" action="{{ route('trust.institutions.index') }}"
          class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-5">
            <div class="lg:col-span-1">
                <label for="q" class="mb-2 block text-sm font-bold">{{ __('trust.list.search') }}</label>
                <input id="q" type="search" name="q" maxlength="100"
                       value="{{ $filters['q'] ?? '' }}"
                       placeholder="{{ __('trust.list.search_placeholder') }}"
                       class="w-full rounded-xl border border-slate-300 px-4 py-3 focus:border-[#07655d]">
                @error('q') <p class="mt-1 text-sm text-rose-700">{{ $message }}</p> @enderror
            </div>

            @include('trust.partials.filters')

            <div>
                <label for="status" class="mb-2 block text-sm font-bold">{{ __('trust.list.status') }}</label>
                <select id="status" name="status" class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3">
                    <option value="">{{ __('trust.list.any') }}</option>
                    @foreach (['scored', 'insufficient_data', 'no_data'] as $status)
                        <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>
                            {{ __('trust.status.'.$status) }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="mt-5 flex flex-wrap gap-3">
            <button type="submit" class="rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054f49]">
                {{ __('trust.list.apply') }}
            </button>
            <a href="{{ route('trust.institutions.index') }}"
               class="rounded-xl border border-slate-300 px-5 py-3 text-sm font-bold text-slate-700 hover:bg-slate-50">
                {{ __('trust.list.reset') }}
            </a>
        </div>
    </form>

    <p class="text-sm font-semibold text-slate-600">
        {{ __('trust.list.results', ['count' => TrustDisplay::number($institutions->total())]) }}
    </p>

    @if ($institutions->isEmpty())
        <div class="rounded-3xl border border-dashed border-slate-300 bg-white p-10 text-center text-slate-500">
            {{ __('trust.list.empty') }}
        </div>
    @else
        <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
            @foreach ($institutions as $institution)
                @php $trust = PublicTrustView::make($institution->trustScore); @endphp
                <article class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-[#07655d]">
                            {{ TrustDisplay::category($institution->category->value) }}
                        </p>
                        <h2 class="mt-2 text-lg font-extrabold leading-snug">{{ $institution->name }}</h2>
                        <p class="mt-1 text-sm text-slate-500">
                            {{ TrustDisplay::district($institution->district) }}, {{ TrustDisplay::division($institution->division) }}
                        </p>
                    </div>

                    <div class="mt-5 flex items-end justify-between gap-3">
                        <div>
                            @include('trust.partials.score-badge', ['trust' => $trust])
                            <p class="mt-2 text-xs text-slate-500">
                                {{ __('trust.list.cases', ['count' => TrustDisplay::number($trust['eligible_case_count'])]) }}
                            </p>
                        </div>
                        <a href="{{ route('trust.institutions.show', $institution) }}"
                           class="rounded-xl border border-[#07655d] px-3 py-2 text-sm font-bold text-[#07655d] hover:bg-[#07655d] hover:text-white">
                            {{ __('trust.list.view') }}
                        </a>
                    </div>
                </article>
            @endforeach
        </div>

        <div>{{ $institutions->links() }}</div>
    @endif

</section>
@endsection
