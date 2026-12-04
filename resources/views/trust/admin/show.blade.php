@extends('layouts.site')
@use('App\Support\TrustDisplay')
@use('App\Services\Trust\PublicTrustView')

@section('title', $institution->name.' — '.__('trust.admin.heading'))

@section('content')

@include('trust.partials.subnav')

@php
    $score = $institution->trustScore;
    $o = $editing;
@endphp

<section class="mx-auto max-w-7xl space-y-6 px-5 py-10">

    <a href="{{ route('trust.admin.index') }}" class="text-sm font-bold text-[#07655d] hover:underline">← {{ __('trust.admin.heading') }}</a>

    @include('trust.admin._flash')

    {{-- Score summary --}}
    <div class="flex flex-col gap-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm md:flex-row md:items-center md:justify-between">
        <div>
            <h1 class="text-2xl font-extrabold">{{ $institution->name }}</h1>
            <p class="text-sm text-slate-500">UUID: <code>{{ $institution->uuid }}</code></p>
            <p class="mt-2 text-sm text-slate-600">
                {{ __('trust.profile.eligible_cases') }}: <strong>{{ $score?->eligible_case_count ?? 0 }}</strong> ·
                {{ __('trust.admin.estimate') }}: <strong>{{ $score?->estimate ?? '—' }}</strong> ·
                {{ __('trust.profile.version') }}: <strong>{{ $score?->calculation_version ?? config('trust.version') }}</strong>
            </p>
        </div>
        <div class="flex items-center gap-4">
            @include('trust.partials.score-badge', ['trust' => PublicTrustView::make($score)])
            <form method="POST" action="{{ route('trust.admin.recalculate', $institution) }}">
                @csrf
                <button class="rounded-xl bg-amber-600 px-4 py-2 text-sm font-bold text-white hover:bg-amber-700">↻ {{ __('trust.admin.recalculate') }}</button>
            </form>
            <a href="{{ route('trust.institutions.show', $institution) }}" class="text-sm font-bold text-[#07655d] underline">{{ __('trust.list.view') }}</a>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">

        {{-- Add / edit synthetic outcome --}}
        <form method="POST"
              action="{{ $o ? route('trust.admin.outcomes.update', $o) : route('trust.admin.outcomes.store') }}"
              class="space-y-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm" id="outcome-form">
            @csrf
            @if ($o) @method('PATCH') @endif
            <input type="hidden" name="institution_uuid" value="{{ $institution->uuid }}">

            <h2 class="text-lg font-extrabold">{{ $o ? __('trust.admin.edit').' #'.$o->id : __('trust.admin.new_outcome') }}</h2>

            <div>
                <label for="case_uuid" class="mb-1 block text-sm font-bold">{{ __('trust.admin.case_uuid') }}</label>
                <input id="case_uuid" name="case_uuid" value="{{ old('case_uuid', $o?->case_uuid) }}"
                       class="w-full rounded-xl border border-slate-300 px-4 py-2 font-mono text-xs">
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="verification_state" class="mb-1 block text-sm font-bold">{{ __('trust.admin.verification_state') }} *</label>
                    <select id="verification_state" name="verification_state" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                        @foreach ($options['states'] as $state)
                            <option value="{{ $state }}" @selected(old('verification_state', $o?->verification_state?->value ?? 'verified') === $state)>{{ __('trust.states.'.$state) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="outcome" class="mb-1 block text-sm font-bold">{{ __('trust.admin.outcome') }} *</label>
                    <select id="outcome" name="outcome" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                        @foreach ($options['outcomes'] as $outcome)
                            <option value="{{ $outcome }}" @selected(old('outcome', $o?->outcome?->value ?? 'resolved') === $outcome)>{{ __('trust.outcomes.'.$outcome) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="effective_date" class="mb-1 block text-sm font-bold">{{ __('trust.admin.effective_date') }} *</label>
                    <input id="effective_date" type="date" name="effective_date" max="{{ now()->toDateString() }}"
                           value="{{ old('effective_date', $o?->effective_date?->toDateString() ?? now()->toDateString()) }}"
                           class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label for="response_days" class="mb-1 block text-sm font-bold">{{ __('trust.admin.response_days') }}</label>
                    <input id="response_days" type="number" min="0" max="3650" name="response_days"
                           value="{{ old('response_days', $o?->response_days) }}"
                           class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
            </div>

            <div>
                <label for="review_note" class="mb-1 block text-sm font-bold">{{ __('trust.admin.review_note') }}</label>
                <input id="review_note" name="review_note" maxlength="255" value="{{ old('review_note', $o?->review_note) }}"
                       class="w-full rounded-xl border border-slate-300 px-4 py-2">
            </div>

            <div class="flex gap-3">
                <button class="rounded-xl bg-[#07655d] px-5 py-2 text-sm font-bold text-white hover:bg-[#054f49]">{{ __('trust.admin.save') }}</button>
                @if ($o)
                    <a href="{{ route('trust.admin.show', $institution) }}" class="rounded-xl border border-slate-300 px-5 py-2 text-sm font-bold">{{ __('trust.admin.cancel') }}</a>
                @endif
            </div>
        </form>

        {{-- Edit institution --}}
        <form method="POST" action="{{ route('trust.admin.update', $institution) }}"
              class="space-y-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
            @csrf
            @method('PATCH')
            <h2 class="text-lg font-extrabold">{{ __('trust.admin.edit_institution') }}</h2>
            @include('trust.admin._institution-form', ['institution' => $institution])
            <button class="rounded-xl bg-[#07655d] px-5 py-2 text-sm font-bold text-white hover:bg-[#054f49]">{{ __('trust.admin.save') }}</button>
        </form>
    </div>

    {{-- Outcomes --}}
    <div class="overflow-x-auto rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-extrabold">{{ __('trust.admin.outcomes') }} ({{ $outcomes->count() }})</h2>
        <table class="mt-4 w-full text-left text-xs">
            <thead class="border-b border-slate-200 text-slate-500">
                <tr>
                    <th class="py-2 pr-2">#</th>
                    <th class="py-2 pr-2">Case UUID</th>
                    <th class="py-2 pr-2">{{ __('trust.admin.verification_state') }}</th>
                    <th class="py-2 pr-2">{{ __('trust.admin.outcome') }}</th>
                    <th class="py-2 pr-2">{{ __('trust.admin.effective_date') }}</th>
                    <th class="py-2 pr-2">{{ __('trust.admin.response_days') }}</th>
                    <th class="py-2 pr-2">{{ __('trust.admin.eligible') }}</th>
                    <th class="py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($outcomes as $row)
                    <tr>
                        <td class="py-2 pr-2">{{ $row->id }}</td>
                        <td class="py-2 pr-2 font-mono">{{ \Illuminate\Support\Str::limit($row->case_uuid, 13, '…') }}</td>
                        <td class="py-2 pr-2">{{ __('trust.states.'.$row->verification_state->value) }}</td>
                        <td class="py-2 pr-2">{{ __('trust.outcomes.'.$row->outcome->value) }}</td>
                        <td class="py-2 pr-2">{{ $row->effective_date->toDateString() }}</td>
                        <td class="py-2 pr-2">{{ $row->response_days ?? '—' }}</td>
                        <td class="py-2 pr-2">
                            @if ($contributions->contains('verified_case_outcome_id', $row->id))
                                <span class="rounded bg-emerald-100 px-2 py-0.5 font-bold text-emerald-800">{{ __('trust.admin.yes') }}</span>
                            @else
                                <span class="rounded bg-slate-100 px-2 py-0.5 text-slate-600">{{ __('trust.admin.no') }}</span>
                            @endif
                        </td>
                        <td class="flex gap-2 py-2">
                            <a href="{{ route('trust.admin.outcomes.edit', $row) }}#outcome-form" class="font-bold text-[#07655d] underline">{{ __('trust.admin.edit') }}</a>
                            <form method="POST" action="{{ route('trust.admin.outcomes.destroy', $row) }}">
                                @csrf
                                @method('DELETE')
                                <button class="font-bold text-rose-700 underline">{{ __('trust.admin.delete') }}</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Contributions --}}
        <div class="overflow-x-auto rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-lg font-extrabold">{{ __('trust.admin.contributions') }} ({{ $contributions->count() }})</h2>
            <table class="mt-4 w-full text-left text-xs">
                <thead class="border-b border-slate-200 text-slate-500">
                    <tr>
                        <th class="py-2 pr-2">Case UUID</th>
                        <th class="py-2 pr-2">{{ __('trust.admin.outcome') }}</th>
                        <th class="py-2 pr-2">{{ __('trust.admin.points') }}</th>
                        <th class="py-2">{{ __('trust.profile.response_component') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($contributions as $c)
                        <tr>
                            <td class="py-2 pr-2 font-mono">{{ \Illuminate\Support\Str::limit($c->case_uuid, 13, '…') }}</td>
                            <td class="py-2 pr-2">{{ __('trust.outcomes.'.$c->outcome->value) }}</td>
                            <td class="py-2 pr-2 font-bold">{{ $c->outcome_points }}</td>
                            <td class="py-2">{{ $c->response_points ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- Audit log --}}
        <div class="overflow-x-auto rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-lg font-extrabold">{{ __('trust.admin.audit') }}</h2>
            <table class="mt-4 w-full text-left text-xs">
                <thead class="border-b border-slate-200 text-slate-500">
                    <tr>
                        <th class="py-2 pr-2">{{ __('trust.admin.when') }}</th>
                        <th class="py-2 pr-2">{{ __('trust.admin.reason') }}</th>
                        <th class="py-2 pr-2">{{ __('trust.admin.by') }}</th>
                        <th class="py-2 pr-2">{{ __('trust.admin.changed') }}</th>
                        <th class="py-2">Score</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($logs as $log)
                        <tr>
                            <td class="py-2 pr-2">{{ $log->created_at->timezone('Asia/Dhaka')->format('d M H:i:s') }}</td>
                            <td class="py-2 pr-2 font-mono">{{ $log->reason }}</td>
                            <td class="py-2 pr-2">{{ $log->user?->name ?? __('trust.admin.system') }}</td>
                            <td class="py-2 pr-2">{{ $log->changed ? __('trust.admin.yes') : __('trust.admin.no') }}</td>
                            <td class="py-2">{{ $log->previous_result['score'] ?? '—' }} → <strong>{{ $log->new_result['score'] ?? '—' }}</strong></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

</section>
@endsection
