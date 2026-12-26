@php
    $caseDate = static fn (?string $value): string => \App\Support\CasePresentation::date($value);
    $caseStage = $case['case_stage'];
    $caseOptions = $case['allowed_case_stages'];
@endphp

<section id="case-tracking" data-case-admin class="min-w-0 space-y-6" aria-labelledby="case-admin-heading">
    <section class="rounded-2xl border border-teal-200 bg-white p-5 shadow-sm sm:p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h2 id="case-admin-heading" class="text-2xl font-extrabold">{{ __('cases.ui.admin_title') }}</h2>
                <p class="mt-2 max-w-3xl leading-7 text-slate-700">{{ __('cases.ui.admin_intro') }}</p>
            </div>
            <p class="rounded-xl border border-teal-300 bg-teal-50 px-4 py-3 font-bold text-teal-950" data-current-case-stage="{{ $caseStage }}">
                {{ __('cases.stages.'.$caseStage) }}
            </p>
        </div>
        <dl class="mt-5 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
            <div><dt class="text-sm font-semibold text-slate-600">{{ __('cases.ui.reference') }}</dt><dd class="mt-1 break-all font-bold">{{ $case['reference'] ?: __('cases.ui.not_recorded') }}</dd></div>
            <div><dt class="text-sm font-semibold text-slate-600">{{ __('cases.ui.current_stage') }}</dt><dd class="mt-1 font-bold">{{ __('cases.stages.'.$caseStage) }}</dd></div>
            <div><dt class="text-sm font-semibold text-slate-600">{{ __('cases.ui.submitted_at') }}</dt><dd class="mt-1 font-semibold">@if ($case['submitted_at'])<time datetime="{{ $case['submitted_at'] }}">{{ $caseDate($case['submitted_at']) }}</time>@else{{ __('cases.ui.not_recorded') }}@endif</dd></div>
            <div><dt class="text-sm font-semibold text-slate-600">{{ __('cases.ui.last_updated') }}</dt><dd class="mt-1 font-semibold">@if ($case['last_updated_at'])<time datetime="{{ $case['last_updated_at'] }}">{{ $caseDate($case['last_updated_at']) }}</time>@else{{ __('cases.ui.not_recorded') }}@endif</dd></div>
        </dl>
        @if ($case['report_status'] === 'rejected')
            <p class="mt-5 rounded-xl border border-rose-200 bg-rose-50 p-4 leading-7 text-rose-950"><strong>{{ __('cases.ui.report_state') }}: {{ __('report_making.statuses.rejected') }}.</strong> {{ __('cases.ui.rejected_admin') }}</p>
        @elseif ($case['report_status'] === 'closed' || $caseStage === 'closed')
            <p class="mt-5 rounded-xl border border-slate-200 bg-slate-50 p-4 leading-7 text-slate-800">{{ __('cases.ui.closed_admin') }}</p>
        @endif
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6" aria-labelledby="case-update-heading">
        <h2 id="case-update-heading" class="text-xl font-extrabold">{{ __('cases.ui.update_stage') }}</h2>
        <p class="mt-3 rounded-xl border border-teal-200 bg-teal-50 p-4 leading-7 text-teal-950">{{ __('cases.ui.stage_change_notice') }}</p>

        @if (count($caseOptions) > 0)
            <form method="POST" action="{{ route('admin.reports.case-stage', $report) }}" data-case-stage-form
                  data-confirm-title="{{ __('cases.ui.confirm_stage_title') }}"
                  data-confirm-message="{{ __('cases.ui.confirm_stage_message') }}"
                  data-confirm-confirm="{{ __('cases.ui.confirm_stage') }}"
                  data-confirm-cancel="{{ __('cases.ui.cancel') }}"
                  data-submitting-label="{{ __('cases.ui.saving_stage') }}"
                  class="mt-5 space-y-6">
                @csrf
                <input type="hidden" name="revision" value="{{ $case['case_revision'] }}">
                <p data-case-field-error="revision" role="alert" class="rounded-xl bg-rose-50 p-4 text-rose-900 empty:hidden">@error('revision'){{ $message }}@enderror</p>

                <fieldset aria-describedby="case-stage-error">
                    <legend class="mb-3 text-lg font-bold">{{ __('cases.ui.next_stage') }}</legend>
                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach ($caseOptions as $option)
                            <label for="case-stage-{{ $option }}" class="flex min-h-14 cursor-pointer items-center gap-3 rounded-xl border border-slate-300 bg-white p-4 font-semibold text-slate-900 focus-within:ring-2 focus-within:ring-[#07655d] focus-within:ring-offset-2 has-[:checked]:border-[#07655d] has-[:checked]:bg-teal-50">
                                <input id="case-stage-{{ $option }}" type="radio" name="case_stage" value="{{ $option }}" required @checked(old('case_stage') === $option)
                                       aria-invalid="{{ $errors->has('case_stage') ? 'true' : 'false' }}" class="h-5 w-5 shrink-0 accent-[#07655d]">
                                <span>{{ __('cases.stages.'.$option) }}</span>
                            </label>
                        @endforeach
                    </div>
                    <p id="case-stage-error" data-case-field-error="case_stage" role="alert" class="mt-2 text-sm font-semibold text-rose-800 empty:hidden">@error('case_stage'){{ $message }}@enderror</p>
                </fieldset>

                <div>
                    <label for="case-explanation" class="mb-2 block text-lg font-bold">{{ __('cases.ui.explanation') }}</label>
                    <p id="case-explanation-help" class="mb-3 rounded-xl border border-amber-300 bg-amber-50 p-4 leading-7 text-amber-950">{{ __('cases.ui.explanation_help') }}</p>
                    <textarea id="case-explanation" name="explanation" rows="5" required minlength="10" maxlength="2000"
                              placeholder="{{ __('cases.ui.explanation_placeholder') }}"
                              aria-invalid="{{ $errors->has('explanation') ? 'true' : 'false' }}"
                              aria-describedby="case-explanation-help case-explanation-error"
                              class="block w-full rounded-xl border border-slate-400 bg-white px-4 py-3 text-base leading-7 focus:border-[#07655d] focus:outline-none focus:ring-2 focus:ring-[#07655d] focus:ring-offset-2">{{ is_string(old('explanation')) ? old('explanation') : '' }}</textarea>
                    <p id="case-explanation-error" data-case-field-error="explanation" role="alert" class="mt-2 text-sm font-semibold text-rose-800 empty:hidden">@error('explanation'){{ $message }}@enderror</p>
                </div>

                <div class="rounded-xl border border-slate-300 bg-slate-50 p-4">
                    <label for="case-private-notes" class="mb-2 block text-lg font-bold">{{ __('cases.ui.private_notes') }}</label>
                    <p id="case-private-notes-help" class="mb-3 leading-7 text-slate-700">{{ __('cases.ui.private_notes_help') }}</p>
                    <textarea id="case-private-notes" name="private_notes" rows="4" maxlength="2000"
                              placeholder="{{ __('cases.ui.private_notes_placeholder') }}"
                              aria-invalid="{{ $errors->has('private_notes') ? 'true' : 'false' }}"
                              aria-describedby="case-private-notes-help case-private-notes-error"
                              class="block w-full rounded-xl border border-slate-400 bg-white px-4 py-3 text-base leading-7 focus:border-[#07655d] focus:outline-none focus:ring-2 focus:ring-[#07655d] focus:ring-offset-2">{{ is_string(old('private_notes')) ? old('private_notes') : '' }}</textarea>
                    <p id="case-private-notes-error" data-case-field-error="private_notes" role="alert" class="mt-2 text-sm font-semibold text-rose-800 empty:hidden">@error('private_notes'){{ $message }}@enderror</p>
                </div>

                <noscript><label class="flex min-h-11 items-start gap-3 rounded-xl border border-slate-300 p-4 font-semibold"><input type="checkbox" required name="confirmed" value="1" class="mt-1 h-5 w-5 shrink-0 accent-[#07655d]"><span>{{ __('cases.ui.confirm_stage_reviewed') }}</span></label></noscript>
                <p data-case-form-status role="status" aria-live="polite" tabindex="-1" class="rounded-xl border border-slate-200 bg-slate-50 p-4 leading-7 outline-none focus:ring-2 focus:ring-[#07655d] empty:hidden"></p>
                <button type="submit" data-case-stage-submit class="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-[#07655d] px-5 py-3 text-base font-bold text-white hover:bg-[#054e48] focus:outline-none focus:ring-2 focus:ring-[#07655d] focus:ring-offset-2 disabled:cursor-wait disabled:opacity-60 sm:w-auto">
                    <svg aria-hidden="true" class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6"/></svg>
                    <span>{{ __('cases.ui.save_stage') }}</span>
                </button>
            </form>
        @else
            <p class="mt-5 rounded-xl bg-slate-50 p-4 leading-7 text-slate-700">{{ __('cases.ui.no_next_stage') }}</p>
        @endif
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6" aria-labelledby="case-admin-history-heading">
        <h2 id="case-admin-history-heading" class="text-xl font-extrabold">{{ __('cases.ui.timeline') }}</h2>
        <p class="mt-2 leading-7 text-slate-700">{{ __('cases.ui.timeline_intro') }}</p>
        <ol data-case-timeline class="mt-5 space-y-4">
            @forelse ($case['timeline'] as $entry)
                <li data-case-event="{{ $entry['type'] }}" data-case-event-id="{{ $entry['id'] }}" class="min-w-0 rounded-xl border border-slate-200 p-4 sm:p-5">
                    <div class="flex items-start gap-3">
                        <span aria-hidden="true" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-teal-50 text-[#07655d]">
                            @if ($entry['type'] === 'submission')
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 6H6a2 2 0 0 0-2 2v12h16V8a2 2 0 0 0-2-2h-2M9 4h6v4H9zM8 13h8M8 17h5"/></svg>
                            @elseif ($entry['type'] === 'follow_up')
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M7 8h10M7 12h7M4 4h16v14H9l-5 3z"/></svg>
                            @else
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6"/></svg>
                            @endif
                        </span>
                        <div class="min-w-0 flex-1">
                            <h3 class="text-lg font-bold">{{ __('cases.ui.event_'.$entry['type']) }}</h3>
                            <time datetime="{{ $entry['occurred_at'] }}" class="mt-1 block text-sm leading-6 text-slate-600">{{ $caseDate($entry['occurred_at']) }}</time>
                            @if ($entry['type'] === 'case_stage_changed')
                                <p class="mt-3 font-semibold">{{ __('cases.stages.'.$entry['previous_stage']) }} <span aria-hidden="true">→</span> {{ __('cases.stages.'.$entry['case_stage']) }}</p>
                                @if (filled($entry['explanation'] ?? null))
                                    <p class="mt-3 text-sm font-bold text-teal-900">{{ __('cases.ui.citizen_visible') }}</p>
                                    <p class="mt-1 whitespace-pre-line break-words leading-7 text-slate-800">{{ $entry['explanation'] }}</p>
                                @endif
                                @if (filled($entry['administrator']['name'] ?? null))<p class="mt-3 text-sm text-slate-600">{{ __('cases.ui.changed_by') }}: {{ $entry['administrator']['name'] }}</p>@endif
                                @if (filled($entry['private_notes'] ?? null))
                                    <details data-case-private-notes class="group mt-4 rounded-xl border border-amber-300 bg-amber-50 px-4">
                                        <summary class="flex min-h-11 cursor-pointer items-center justify-between gap-3 py-3 font-bold text-amber-950 focus:outline-none focus:ring-2 focus:ring-[#07655d]">
                                            <span>{{ __('cases.ui.private_admin_only') }}</span>
                                            <svg aria-hidden="true" class="h-5 w-5 shrink-0 group-open:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>
                                        </summary>
                                        <p class="whitespace-pre-line break-words pb-4 leading-7 text-slate-900">{{ $entry['private_notes'] }}</p>
                                    </details>
                                @endif
                            @elseif ($entry['type'] === 'follow_up')
                                <p class="mt-3 whitespace-pre-line break-words leading-7 text-slate-800">{{ $entry['content'] }}</p>
                                @if (filled($entry['citizen']['name'] ?? null))<p class="mt-3 text-sm text-slate-600">{{ __('cases.ui.citizen') }}: {{ $entry['citizen']['name'] }}</p>@endif
                            @else
                                <p class="mt-3 font-semibold">{{ __('cases.stages.received') }}</p>
                            @endif
                        </div>
                    </div>
                </li>
            @empty
                <li class="rounded-xl bg-slate-50 p-4 leading-7 text-slate-700">{{ __('cases.ui.timeline_empty') }}</li>
            @endforelse
        </ol>
    </section>

    <section id="case-follow-ups" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6" aria-labelledby="case-admin-follow-ups-heading">
        <h2 id="case-admin-follow-ups-heading" class="text-xl font-extrabold">{{ __('cases.ui.follow_ups') }}</h2>
        <p class="mt-2 leading-7 text-slate-700">{{ __('cases.ui.follow_ups_intro') }}</p>
        <div class="mt-5 space-y-3">
            @forelse ($case['follow_ups'] as $followUp)
                <details class="rounded-xl border border-slate-300 px-4">
                    <summary class="min-h-11 cursor-pointer break-words py-3 font-semibold leading-7 focus:outline-none focus:ring-2 focus:ring-[#07655d]">
                        <time datetime="{{ $followUp['submitted_at'] }}">{{ $caseDate($followUp['submitted_at']) }}</time>
                        @if (filled($followUp['citizen']['name'] ?? null))<span class="block text-sm text-slate-600">{{ __('cases.ui.citizen') }}: {{ $followUp['citizen']['name'] }}</span>@endif
                        <span class="mt-1 inline-block rounded-full px-2.5 py-0.5 text-xs font-bold {{ ($followUp['approval_status'] ?? 'pending') === 'approved' ? 'bg-emerald-50 text-emerald-800' : (($followUp['approval_status'] ?? 'pending') === 'invalidated' ? 'bg-rose-50 text-rose-800' : 'bg-amber-50 text-amber-800') }}">
                            {{ __('civic_rewards.admin.case_panel_status') }} {{ __('civic_rewards.statuses.'.($followUp['approval_status'] ?? 'pending')) }}
                        </span>
                    </summary>
                    <p class="whitespace-pre-line break-words pb-4 leading-7 text-slate-800">{{ $followUp['content'] }}</p>
                    @if (($followUp['approval_status'] ?? 'pending') === 'pending')
                        <div class="mb-4 grid gap-3 border-t border-slate-200 pt-3 sm:grid-cols-2">
                            <form method="POST" action="{{ route('admin.reports.follow-ups.approve', $followUp['uuid']) }}" class="space-y-2">
                                @csrf
                                <input type="text" name="reason" minlength="10" maxlength="1000" required placeholder="{{ __('civic_rewards.admin.approve_placeholder') }}" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">
                                <button type="submit" class="rounded-lg bg-[#07655d] px-3 py-2 text-xs font-bold text-white hover:bg-[#054e48]">
                                    {{ __('civic_rewards.admin.approve_button') }}
                                </button>
                            </form>
                            <form method="POST" action="{{ route('admin.reports.follow-ups.invalidate', $followUp['uuid']) }}" class="space-y-2">
                                @csrf
                                <input type="text" name="reason" minlength="10" maxlength="1000" required placeholder="{{ __('civic_rewards.admin.invalidate_placeholder') }}" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">
                                <button type="submit" class="rounded-lg border border-rose-300 bg-white px-3 py-2 text-xs font-bold text-rose-800 hover:bg-rose-50">
                                    {{ __('civic_rewards.admin.invalidate_button') }}
                                </button>
                            </form>
                        </div>
                    @elseif (($followUp['approval_status'] ?? 'pending') === 'approved')
                        <form method="POST" action="{{ route('admin.reports.follow-ups.invalidate', $followUp['uuid']) }}" class="mb-4 flex flex-wrap gap-2 border-t border-slate-200 pt-3">
                            @csrf
                            <input type="text" name="reason" minlength="10" maxlength="1000" required placeholder="{{ __('civic_rewards.admin.invalidate_placeholder') }}" class="min-w-[200px] flex-1 rounded-lg border border-slate-300 px-3 py-1.5 text-xs">
                            <button type="submit" class="rounded-lg border border-rose-300 bg-white px-3 py-1.5 text-xs font-bold text-rose-800 hover:bg-rose-50">
                                {{ __('civic_rewards.admin.reverse_button') }}
                            </button>
                        </form>
                    @endif
                </details>
            @empty
                <p class="rounded-xl bg-slate-50 p-4 leading-7 text-slate-700">{{ __('cases.ui.follow_ups_empty') }}</p>
            @endforelse
        </div>
    </section>
</section>
