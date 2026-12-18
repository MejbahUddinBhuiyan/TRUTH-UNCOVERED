@php
    $op = $outcomePanel;
    $outcome = $op['outcome'];
    $input = 'w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm focus:border-[#07655d] focus:outline-none focus:ring-2 focus:ring-[#07655d]/30';
    $badge = fn (?string $status) => match ($status) {
        'approved' => 'border-emerald-200 bg-emerald-50 text-emerald-900',
        'rejected' => 'border-red-200 bg-red-50 text-red-900',
        default => 'border-amber-200 bg-amber-50 text-amber-900',
    };
    $value = fn (string $field) => old($field, $outcome?->{$field} instanceof \DateTimeInterface ? $outcome->{$field}->format('Y-m-d') : $outcome?->{$field});
@endphp
<section id="documented-outcome" class="scroll-mt-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="outcome-heading">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 id="outcome-heading" class="text-xl font-extrabold">{{ __('impact.outcomes.heading') }}</h2>
            <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">{{ __('impact.outcomes.intro') }}</p>
        </div>
        @if ($outcome)
            <span class="rounded-full border px-3 py-1 text-xs font-bold {{ $badge($outcome->verification_status) }}" data-outcome-status="{{ $outcome->verification_status }}">{{ __('impact.outcomes.statuses.'.$outcome->verification_status) }}</span>
        @endif
    </div>
    @include('admin.reports.partials._workflow_flash', ['section' => 'documented-outcome'])

    @if ($outcome)
        <dl class="mt-5 grid gap-4 text-sm md:grid-cols-2">
            <div><dt class="font-semibold text-slate-600">{{ __('impact.outcomes.type') }}</dt><dd>{{ __('impact.outcome_types.'.$outcome->outcome_type) }}</dd></div>
            <div><dt class="font-semibold text-slate-600">{{ __('impact.outcomes.date') }}</dt><dd>{{ $outcome->outcome_date?->format('d M Y') }}</dd></div>
            <div class="md:col-span-2"><dt class="font-semibold text-slate-600">{{ __('impact.outcomes.internal_explanation') }}</dt><dd class="whitespace-pre-line break-words">{{ $outcome->internal_explanation }}</dd></div>
            @if ($outcome->supporting_reference)<div><dt class="font-semibold text-slate-600">{{ __('impact.outcomes.supporting_reference') }}</dt><dd class="break-words">{{ $outcome->supporting_reference }}</dd></div>@endif
            <div class="md:col-span-2"><dt class="font-semibold text-slate-600">{{ __('impact.outcomes.public_summary') }}</dt><dd class="whitespace-pre-line break-words">{{ $outcome->public_summary_en }}@if ($outcome->public_summary_bn)<br><span lang="bn">{{ $outcome->public_summary_bn }}</span>@endif</dd></div>
            <div><dt class="font-semibold text-slate-600">{{ __('impact.outcomes.recorded_by') }}</dt><dd>{{ $outcome->recorder?->name ?? __('multi_admin.common.former_admin') }}</dd></div>
            @if ($outcome->verifier)<div><dt class="font-semibold text-slate-600">{{ __('impact.outcomes.verified_by') }}</dt><dd>{{ $outcome->verifier->name }} &middot; {{ $outcome->verified_at?->copy()->timezone('Asia/Dhaka')->format('d M Y') }}</dd></div>@endif
        </dl>

        @if ($outcome->verification_status === 'pending')
            @if ($outcome->recorded_by === auth()->id())
                <p class="mt-4 rounded-xl bg-amber-50 p-4 text-sm text-amber-950">{{ __('impact.outcomes.needs_other_admin') }}</p>
            @else
                <form method="POST" action="{{ route('admin.reports.outcome.verify', $report) }}" class="mt-5 space-y-3 rounded-xl border border-teal-200 bg-[#f4f9f6] p-4">
                    @csrf
                    <input type="hidden" name="outcome_version" value="{{ $outcome->version }}">
                    <label for="verification_note" class="block text-sm font-semibold">{{ __('impact.outcomes.verification_note') }}</label>
                    <textarea id="verification_note" name="verification_note" rows="2" maxlength="1000" class="{{ $input }}"></textarea>
                    <div class="flex flex-wrap gap-3">
                        <button type="submit" name="decision" value="approve" class="inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054e48]">{{ __('impact.outcomes.approve') }}</button>
                        <button type="submit" name="decision" value="reject" class="inline-flex min-h-11 items-center rounded-xl border border-red-300 px-5 py-3 text-sm font-bold text-red-800 hover:bg-red-50">{{ __('impact.outcomes.reject') }}</button>
                    </div>
                </form>
            @endif
        @endif
    @endif

    @if ($op['canRecord'])
        <details class="mt-5" @if (! $outcome || $errors->has('outcome_type') || $errors->has('public_summary_en')) open @endif>
            <summary class="min-h-11 cursor-pointer py-2 text-sm font-bold text-[#07655d]">{{ $outcome ? __('impact.outcomes.edit') : __('impact.outcomes.record') }}</summary>
            <form method="POST" action="{{ route('admin.reports.outcome.store', $report) }}" class="mt-3 space-y-4">
                @csrf
                @if ($outcome)<input type="hidden" name="outcome_version" value="{{ $outcome->version }}"><p class="text-xs text-amber-800">{{ __('impact.outcomes.edit_warning') }}</p>@endif
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="outcome_type" class="mb-2 block text-sm font-semibold">{{ __('impact.outcomes.type') }}</label>
                        <select id="outcome_type" name="outcome_type" required class="{{ $input }}">
                            @foreach (\App\Models\CaseOutcome::TYPES as $type)
                                <option value="{{ $type }}" @selected($value('outcome_type') === $type)>{{ __('impact.outcome_types.'.$type) }}</option>
                            @endforeach
                        </select>
                        @error('outcome_type')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="outcome_date" class="mb-2 block text-sm font-semibold">{{ __('impact.outcomes.date') }}</label>
                        <input id="outcome_date" name="outcome_date" type="date" required max="{{ now()->toDateString() }}" value="{{ $value('outcome_date') }}" class="{{ $input }}">
                        @error('outcome_date')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
                    </div>
                    <div class="md:col-span-2">
                        <label for="internal_explanation" class="mb-2 block text-sm font-semibold">{{ __('impact.outcomes.internal_explanation') }}</label>
                        <textarea id="internal_explanation" name="internal_explanation" rows="3" required minlength="10" maxlength="3000" class="{{ $input }}">{{ $value('internal_explanation') }}</textarea>
                    </div>
                    <div class="md:col-span-2">
                        <label for="supporting_reference" class="mb-2 block text-sm font-semibold">{{ __('impact.outcomes.supporting_reference_optional') }}</label>
                        <input id="supporting_reference" name="supporting_reference" maxlength="190" value="{{ $value('supporting_reference') }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label for="public_summary_en" class="mb-2 block text-sm font-semibold">{{ __('impact.outcomes.public_summary_en') }}</label>
                        <textarea id="public_summary_en" name="public_summary_en" rows="3" required minlength="20" maxlength="1000" class="{{ $input }}">{{ $value('public_summary_en') }}</textarea>
                        @error('public_summary_en')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="public_summary_bn" class="mb-2 block text-sm font-semibold">{{ __('impact.outcomes.public_summary_bn') }}</label>
                        <textarea id="public_summary_bn" name="public_summary_bn" lang="bn" rows="3" maxlength="1000" class="{{ $input }}">{{ $value('public_summary_bn') }}</textarea>
                    </div>
                </div>
                <p class="rounded-lg bg-slate-50 p-3 text-xs leading-5 text-slate-600">{{ __('impact.outcomes.accuracy_notice') }}</p>
                <button type="submit" class="inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054e48]">{{ __('impact.outcomes.save') }}</button>
            </form>
        </details>
    @elseif (! $outcome)
        <p class="mt-5 rounded-xl bg-slate-50 px-4 py-4 text-sm text-slate-600">{{ __('impact.outcomes.not_eligible') }}</p>
    @endif

    @if ($op['stories']->isNotEmpty())
        <h3 class="mt-6 font-extrabold">{{ __('impact.outcomes.linked_stories') }}</h3>
        <ul class="mt-2 space-y-2 text-sm">
            @foreach ($op['stories'] as $linked)
                <li><a href="{{ route('admin.impact-stories.show', $linked) }}" class="font-semibold text-[#07655d] underline">{{ $linked->title_en }}</a> &middot; {{ __('impact.statuses.'.$linked->status) }}</li>
            @endforeach
        </ul>
    @endif
    @if ($op['canCreateStory'])
        <a href="{{ route('admin.impact-stories.create', ['report' => $report->uuid]) }}" class="mt-5 inline-flex min-h-11 items-center rounded-xl border border-[#07655d] px-5 py-3 text-sm font-bold text-[#07655d] hover:bg-[#eff7f2]">{{ __('impact.outcomes.create_story') }}</a>
    @endif
</section>
