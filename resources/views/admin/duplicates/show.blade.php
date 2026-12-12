@extends('layouts.admin')

@section('title', __('duplicates.compare.heading'))

@section('content')

@include('admin.duplicates._nav', ['active' => 'suggestions'])

<section class="mx-auto max-w-7xl space-y-6 px-5 py-8">

    <a href="{{ route('duplicates.index') }}" class="text-sm font-bold text-[#07655d] underline">← {{ __('duplicates.compare.back') }}</a>

    @include('admin.duplicates._flash')

    @php
        $level = $match->level();
        $reasons = $match->match_reason_codes ?? [];
    @endphp

    <p class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs font-semibold text-amber-900">
        {{ __('duplicates.disclaimer') }}
    </p>

    <div class="grid gap-4 lg:grid-cols-2">
        @include('admin.duplicates._report-card', ['report' => $match->reportA, 'heading' => __('duplicates.compare.original'), 'evidence' => $evidenceA])
        @include('admin.duplicates._report-card', ['report' => $match->reportB, 'heading' => __('duplicates.compare.potential'), 'evidence' => $evidenceB])
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <div class="space-y-3 rounded-2xl border border-slate-200 bg-white p-5">
            <h2 class="text-sm font-extrabold uppercase tracking-wide text-[#07655d]">{{ __('duplicates.compare.scores') }}</h2>
            @include('admin.duplicates._score-bar', ['label' => __('duplicates.compare.text'), 'value' => $match->text_similarity])
            @include('admin.duplicates._score-bar', ['label' => __('duplicates.compare.location'), 'value' => $match->location_similarity])
            @include('admin.duplicates._score-bar', ['label' => __('duplicates.compare.time'), 'value' => $match->time_similarity])
            @include('admin.duplicates._score-bar', ['label' => __('duplicates.compare.overall'), 'value' => $match->overall_similarity])
            <div class="text-sm font-bold">{{ __('duplicates.levels.'.$level) }}</div>
            @if ($match->distance_km !== null)
                <div class="text-sm text-slate-600">{{ __('duplicates.compare.distance') }}: {{ number_format($match->distance_km, 2) }} {{ __('duplicates.compare.km') }}</div>
            @endif
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5">
            <h2 class="text-sm font-extrabold uppercase tracking-wide text-[#07655d]">{{ __('duplicates.compare.why') }}</h2>
            <ul class="mt-3 list-disc space-y-1 pl-5 text-sm">
                @foreach ($reasons as $code)
                    @if (in_array($code, \App\Models\DuplicateReportMatch::REASON_CODES, true))
                        <li>{{ __('duplicates.reasons.'.$code) }}</li>
                    @endif
                @endforeach
            </ul>
        </div>
    </div>

    {{-- Decision --}}
    <div class="rounded-2xl border border-slate-200 bg-white p-5">
        <h2 class="text-lg font-extrabold">{{ __('duplicates.decision.heading') }}</h2>

        @if ($match->isPending())
            <form method="POST" action="{{ route('duplicates.decide', $match->id) }}" class="mt-4 space-y-4" x-data>
                @csrf
                <div>
                    <label for="note" class="mb-1 block text-sm font-bold">{{ __('duplicates.decision.note_label') }}</label>
                    <textarea id="note" name="note" rows="3" maxlength="1000"
                              placeholder="{{ __('duplicates.decision.note_placeholder') }}"
                              class="w-full rounded-xl border border-slate-300 px-4 py-2 text-sm">{{ old('note') }}</textarea>
                </div>

                <div class="grid gap-3 md:grid-cols-3">
                    <div>
                        <button type="submit" name="decision" value="confirm"
                                onclick="return confirm({{ \Illuminate\Support\Js::from(__('duplicates.decision.confirm_prompt')) }})"
                                class="w-full rounded-xl bg-[#07655d] px-4 py-2.5 text-sm font-bold text-white hover:bg-[#055149]">
                            {{ __('duplicates.decision.confirm') }}
                        </button>
                        <p class="mt-1 text-xs text-slate-600">{{ __('duplicates.decision.confirm_help') }}</p>
                    </div>
                    <div>
                        <button type="submit" name="decision" value="dismiss"
                                onclick="return confirm({{ \Illuminate\Support\Js::from(__('duplicates.decision.dismiss_prompt')) }})"
                                class="w-full rounded-xl border border-rose-300 bg-white px-4 py-2.5 text-sm font-bold text-rose-800 hover:bg-rose-50">
                            {{ __('duplicates.decision.dismiss') }}
                        </button>
                        <p class="mt-1 text-xs text-slate-600">{{ __('duplicates.decision.dismiss_help') }}</p>
                    </div>
                    <div>
                        <button type="submit" name="decision" value="keep_pending"
                                class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-50">
                            {{ __('duplicates.decision.keep') }}
                        </button>
                        <p class="mt-1 text-xs text-slate-600">{{ __('duplicates.decision.keep_help') }}</p>
                    </div>
                </div>

                <p class="text-xs font-semibold text-slate-600">{{ __('duplicates.decision.preserved') }}</p>
            </form>
        @else
            <dl class="mt-4 grid gap-3 text-sm md:grid-cols-3">
                <div>
                    <dt class="font-bold text-slate-500">{{ __('duplicates.filters.status') }}</dt>
                    <dd>{{ __('duplicates.review_status.'.$match->review_status) }}</dd>
                </div>
                <div>
                    <dt class="font-bold text-slate-500">{{ __('duplicates.decision.reviewed_by') }}</dt>
                    <dd>{{ $match->reviewer?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="font-bold text-slate-500">{{ __('duplicates.decision.reviewed_at') }}</dt>
                    <dd>{{ $match->reviewed_at?->format('Y-m-d H:i') ?? '—' }}</dd>
                </div>
                <div class="md:col-span-3">
                    <dd class="whitespace-pre-line break-words">{{ $match->review_note }}</dd>
                </div>
            </dl>
        @endif

        <h3 class="mt-6 text-sm font-extrabold uppercase tracking-wide text-[#07655d]">{{ __('duplicates.decision.history') }}</h3>
        <ul class="mt-2 space-y-2 text-sm">
            @forelse ($match->events as $event)
                <li class="rounded-xl bg-[#f5f9f6] p-3">
                    <span class="font-bold">{{ __('duplicates.decision.actions.'.$event->action) }}</span>
                    · {{ $event->admin?->name ?? '—' }} · {{ $event->created_at->format('Y-m-d H:i') }}
                    @if ($event->note)
                        <div class="mt-1 whitespace-pre-line break-words text-slate-600">{{ $event->note }}</div>
                    @endif
                </li>
            @empty
                <li class="text-slate-500">{{ __('duplicates.decision.no_history') }}</li>
            @endforelse
        </ul>
    </div>
</section>
@endsection
