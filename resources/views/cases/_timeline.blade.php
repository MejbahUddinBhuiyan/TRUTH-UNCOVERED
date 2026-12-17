@use('App\Support\CasePresentation')

<section class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8" aria-labelledby="case-history-heading" data-case-timeline>
    <h2 id="case-history-heading" class="text-2xl font-extrabold text-[#102f3a]">{{ __('cases.ui.history_heading') }}</h2>

    @if (empty($case['timeline']))
        <p class="mt-5 rounded-2xl bg-slate-50 p-5 leading-7 text-slate-600" data-case-timeline-empty>{{ __('cases.ui.history_empty') }}</p>
    @else
        <ol class="mt-7 space-y-7 border-l-2 border-[#cce3d8] pl-6 sm:pl-8">
            @foreach ($case['timeline'] as $event)
                @php
                    $eventType = in_array($event['type'] ?? '', ['submission', 'case_stage_changed', 'follow_up'], true) ? $event['type'] : 'case_stage_changed';
                    $eventLabel = match ($eventType) {
                        'submission' => 'event_submission',
                        'follow_up' => 'event_follow_up',
                        default => 'event_stage_changed',
                    };
                @endphp
                <li class="relative min-w-0" data-case-event data-event-type="{{ $eventType }}">
                    <span class="absolute -left-[43px] flex h-9 w-9 items-center justify-center rounded-full border border-[#bfe2d6] bg-[#eff7f2] text-[#07655d] ring-4 ring-white sm:-left-[51px]">
                        @include('cases._icon', ['icon' => $eventType])
                    </span>
                    <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
                        <h3 class="text-lg font-bold text-[#102f3a]">{{ __('cases.ui.'.$eventLabel) }}</h3>
                        <time datetime="{{ $event['occurred_at'] }}" class="text-sm leading-7 text-slate-600">{{ CasePresentation::date($event['occurred_at']) }}</time>
                    </div>
                    @if ($eventType === 'submission')
                        <p class="mt-2 leading-7 text-slate-700">{{ __('cases.ui.submission_detail') }}</p>
                    @elseif ($eventType === 'follow_up')
                        <p class="mt-3 whitespace-pre-wrap break-words leading-7 text-slate-700">{{ $event['content'] }}</p>
                    @else
                        <p class="mt-2 font-semibold leading-7 text-[#07655d]">{{ __('cases.ui.stage_changed_detail', ['stage' => __('cases.stages.'.$event['case_stage'])]) }}</p>
                        @if (filled($event['explanation'] ?? null))
                            <p class="mt-3 whitespace-pre-wrap break-words leading-7 text-slate-700">{{ $event['explanation'] }}</p>
                        @endif
                    @endif
                </li>
            @endforeach
        </ol>
    @endif
</section>
