@extends('layouts.site')
@use('App\Support\TrustDisplay')
@use('App\Services\Trust\PublicTrustView')

@section('title', __('trust.admin.heading'))

@section('content')

@include('trust.partials.hero', [
    'eyebrow' => __('trust.nav_admin'),
    'heading' => __('trust.admin.heading'),
    'description' => __('trust.admin.description'),
])

@include('trust.partials.subnav')

<section class="mx-auto max-w-7xl space-y-6 px-5 py-10">

    @include('trust.admin._flash')

    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-xl font-extrabold">{{ __('trust.list.heading') }} ({{ $institutions->total() }})</h2>
        <form method="POST" action="{{ route('trust.admin.recalculate-all') }}">
            @csrf
            <button class="rounded-xl bg-amber-600 px-4 py-2 text-sm font-bold text-white hover:bg-amber-700">
                ↻ {{ __('trust.admin.recalculate_all') }}
            </button>
        </form>
    </div>

    <div class="overflow-x-auto rounded-3xl border border-slate-200 bg-white shadow-sm">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-slate-200 bg-slate-50 text-slate-500">
                <tr>
                    <th class="px-4 py-3">{{ __('trust.admin.name') }}</th>
                    <th class="px-4 py-3">{{ __('trust.profile.location') }}</th>
                    <th class="px-4 py-3">{{ __('trust.admin.outcomes') }}</th>
                    <th class="px-4 py-3">{{ __('trust.profile.eligible_cases') }}</th>
                    <th class="px-4 py-3">{{ __('trust.profile.score') }}</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($institutions as $institution)
                    <tr @class(['opacity-60' => ! $institution->is_active])>
                        <td class="px-4 py-3 font-bold">
                            {{ $institution->name }}
                            @unless ($institution->is_active)
                                <span class="ml-1 rounded bg-slate-200 px-2 py-0.5 text-xs">{{ __('trust.admin.inactive') }}</span>
                            @endunless
                        </td>
                        <td class="px-4 py-3">{{ TrustDisplay::district($institution->district) }}, {{ TrustDisplay::division($institution->division) }}</td>
                        <td class="px-4 py-3">{{ $institution->case_outcomes_count }}</td>
                        <td class="px-4 py-3">{{ $institution->trustScore?->eligible_case_count ?? 0 }}</td>
                        <td class="px-4 py-3">@include('trust.partials.score-badge', ['trust' => PublicTrustView::make($institution->trustScore)])</td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('trust.admin.show', $institution) }}"
                               class="rounded-lg border border-[#07655d] px-3 py-1 font-bold text-[#07655d] hover:bg-[#07655d] hover:text-white">
                                {{ __('trust.admin.manage') }}
                            </a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div>{{ $institutions->links() }}</div>

    <form method="POST" action="{{ route('trust.admin.store') }}"
          class="space-y-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
        @csrf
        <h2 class="text-lg font-extrabold">{{ __('trust.admin.new_institution') }}</h2>
        @include('trust.admin._institution-form')
        <button class="rounded-xl bg-[#07655d] px-5 py-2 text-sm font-bold text-white hover:bg-[#054f49]">
            {{ __('trust.admin.save') }}
        </button>
    </form>

</section>
@endsection
