@php
    $w = $workflow;
    $when = static fn ($date) => $date?->copy()->timezone('Asia/Dhaka')->format('d M Y, h:i A') ?? '—';
    $badge = static fn (string $status): string => match ($status) {
        'pending', 'assigned' => 'border-amber-200 bg-amber-50 text-amber-900',
        'responded', 'in_progress' => 'border-sky-200 bg-sky-50 text-sky-900',
        'reviewed', 'completed' => 'border-emerald-200 bg-emerald-50 text-emerald-900',
        'cancelled' => 'border-slate-200 bg-slate-100 text-slate-700',
        'reassigned' => 'border-indigo-200 bg-indigo-50 text-indigo-900',
        default => 'border-slate-200 bg-slate-50 text-slate-700',
    };
    $input = 'w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm focus:border-[#07655d] focus:outline-none focus:ring-2 focus:ring-[#07655d]/30';
    $primary = 'inline-flex min-h-11 items-center justify-center rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054e48] focus:outline-none focus:ring-2 focus:ring-[#07655d] focus:ring-offset-2';
    $secondary = 'inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-300 px-5 py-3 text-sm font-bold text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-[#07655d]';
    $danger = 'inline-flex min-h-11 items-center justify-center rounded-xl border border-red-300 px-5 py-3 text-sm font-bold text-red-800 hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-red-500';
@endphp

{{-- Evidence requests and citizen responses --}}
<section id="evidence-requests" class="scroll-mt-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="evidence-requests-heading">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 id="evidence-requests-heading" class="text-xl font-extrabold">{{ __('multi_admin.requests.heading') }}</h2>
            <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">{{ __('multi_admin.requests.intro') }}</p>
        </div>
        <p class="rounded-xl bg-slate-50 px-4 py-2 text-sm font-semibold text-slate-700">{{ __('multi_admin.requests.evidence_count', ['count' => $w['evidenceCount']]) }}</p>
    </div>
    @include('admin.reports.partials._workflow_flash', ['section' => 'evidence-requests'])

    <div class="mt-5 space-y-4">
        @forelse ($w['evidenceRequests'] as $request)
            <article class="rounded-xl border border-slate-200 p-4" data-evidence-request="{{ $request->status }}">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <h3 class="font-bold break-words">{{ $request->title }}</h3>
                    <span class="rounded-full border px-3 py-1 text-xs font-bold {{ $badge($request->status) }}">{{ __('multi_admin.requests.statuses.'.$request->status) }}</span>
                </div>
                <p class="mt-1 text-xs text-slate-500">
                    {{ __('multi_admin.requests.requested_by', ['name' => $request->requester?->name ?? __('multi_admin.common.former_admin'), 'date' => $when($request->created_at)]) }}
                    @if ($request->due_date) &middot; {{ __('multi_admin.requests.due', ['date' => $request->due_date->format('d M Y')]) }} @endif
                </p>
                <p class="mt-3 whitespace-pre-line break-words text-sm leading-6 text-slate-700">{{ $request->instructions }}</p>
                @if ($request->internal_note)
                    <p class="mt-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950"><strong>{{ __('multi_admin.common.internal_note') }}:</strong> {{ $request->internal_note }}</p>
                @endif
                @if ($request->responded_at)
                    <div class="mt-3 rounded-lg border border-sky-200 bg-sky-50 p-3 text-sm text-sky-950">
                        <p class="font-bold">{{ __('multi_admin.requests.citizen_response', ['date' => $when($request->responded_at)]) }}</p>
                        @if ($request->response_text)<p class="mt-1 whitespace-pre-line break-words">{{ $request->response_text }}</p>@endif
                        <p class="mt-1">{{ __('multi_admin.requests.new_evidence', ['count' => $request->response_evidence_count]) }}</p>
                        <a href="{{ route('evidence.index', $report) }}" class="mt-2 inline-block font-bold text-[#07655d] underline">{{ __('multi_admin.requests.open_vault') }}</a>
                    </div>
                @endif
                @if ($request->closed_at)
                    <p class="mt-3 text-xs text-slate-500">{{ __('multi_admin.requests.closed_by', ['name' => $request->closer?->name ?? __('multi_admin.common.former_admin'), 'date' => $when($request->closed_at)]) }}@if ($request->close_reason): {{ $request->close_reason }}@endif</p>
                @endif

                @if ($request->isOpen())
                    <p class="mt-3 text-sm text-slate-600">{{ __('multi_admin.requests.review_hint') }}</p>
                    <details class="mt-3">
                        <summary class="min-h-11 cursor-pointer py-2 text-sm font-bold text-red-800">{{ __('multi_admin.requests.cancel') }}</summary>
                        <form method="POST" action="{{ route('admin.reports.evidence-requests.cancel', [$report, $request]) }}" class="mt-3 space-y-3">
                            @csrf
                            <input type="hidden" name="version" value="{{ $request->version }}">
                            <label for="cancel-reason-{{ $request->uuid }}" class="block text-sm font-semibold">{{ __('multi_admin.common.reason') }}</label>
                            <textarea id="cancel-reason-{{ $request->uuid }}" name="reason" rows="2" minlength="10" maxlength="1000" required class="{{ $input }}"></textarea>
                            <button type="submit" class="{{ $danger }}">{{ __('multi_admin.requests.cancel_confirm') }}</button>
                        </form>
                    </details>
                @endif
            </article>
        @empty
            <p class="rounded-xl bg-slate-50 px-4 py-4 text-sm text-slate-600">{{ __('multi_admin.requests.empty') }}</p>
        @endforelse
    </div>

    @if ($w['canRequestEvidence'])
        <form method="POST" action="{{ route('admin.reports.evidence-requests.store', $report) }}" class="mt-6 space-y-4 rounded-xl border border-teal-200 bg-[#f4f9f6] p-5" data-evidence-request-form>
            @csrf
            <input type="hidden" name="review_revision" value="{{ $reviewRevision }}">
            <h3 class="text-lg font-extrabold">{{ __('multi_admin.requests.new') }}</h3>
            <div>
                <label for="request-title" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.requests.title_label') }}</label>
                <input id="request-title" name="title" type="text" minlength="5" maxlength="160" required value="{{ old('title') }}" class="{{ $input }}">
                @error('title')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="request-instructions" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.requests.instructions_label') }}</label>
                <textarea id="request-instructions" name="instructions" rows="4" minlength="10" maxlength="2000" required aria-describedby="request-instructions-help" placeholder="{{ __('multi_admin.requests.instructions_placeholder') }}" class="{{ $input }}">{{ old('instructions') }}</textarea>
                <p id="request-instructions-help" class="mt-2 text-xs text-slate-500">{{ __('multi_admin.requests.instructions_help') }}</p>
                @error('instructions')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label for="request-due" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.requests.due_label') }}</label>
                    <input id="request-due" name="due_date" type="date" min="{{ now()->toDateString() }}" value="{{ old('due_date') }}" class="{{ $input }}">
                    @error('due_date')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="request-internal" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.common.internal_note_optional') }}</label>
                    <textarea id="request-internal" name="internal_note" rows="2" maxlength="2000" class="{{ $input }}">{{ old('internal_note') }}</textarea>
                </div>
            </div>
            <button type="submit" class="{{ $primary }}">{{ __('multi_admin.requests.submit') }}</button>
        </form>
    @elseif (! $w['openEvidenceRequest'])
        <p class="mt-5 text-sm text-slate-600">{{ __('multi_admin.requests.not_available') }}</p>
    @endif
</section>

{{-- Organization assignment --}}
<section id="organization-assignment" class="scroll-mt-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="assignment-heading">
    <h2 id="assignment-heading" class="text-xl font-extrabold">{{ __('multi_admin.assignments.heading') }}</h2>
    <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">{{ __('multi_admin.assignments.intro') }}</p>
    @include('admin.reports.partials._workflow_flash', ['section' => 'organization-assignment'])

    @php $active = $w['activeAssignment']; @endphp
    @if ($active)
        <div class="mt-5 rounded-xl border border-teal-200 bg-[#f4f9f6] p-5" data-active-assignment>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wide text-[#07655d]">{{ __('multi_admin.assignments.current') }}</p>
                    <p class="mt-1 text-lg font-extrabold break-words">{{ $active->organization?->displayName() }}</p>
                </div>
                <span class="rounded-full border px-3 py-1 text-xs font-bold {{ $badge($active->status) }}">{{ __('multi_admin.assignments.statuses.'.$active->status) }}</span>
            </div>
            <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="font-semibold text-slate-600">{{ __('multi_admin.assignments.assigned_at') }}</dt><dd>{{ $when($active->assigned_at) }}</dd></div>
                <div><dt class="font-semibold text-slate-600">{{ __('multi_admin.assignments.assigned_by') }}</dt><dd>{{ $active->assigner?->name ?? __('multi_admin.common.former_admin') }}</dd></div>
                <div class="sm:col-span-2"><dt class="font-semibold text-slate-600">{{ __('multi_admin.assignments.reason') }}</dt><dd class="whitespace-pre-line break-words">{{ $active->reason }}</dd></div>
                @if ($active->instructions)<div class="sm:col-span-2"><dt class="font-semibold text-slate-600">{{ __('multi_admin.assignments.instructions') }}</dt><dd class="whitespace-pre-line break-words">{{ $active->instructions }}</dd></div>@endif
                @if ($active->public_note)<div class="sm:col-span-2"><dt class="font-semibold text-slate-600">{{ __('multi_admin.assignments.public_note') }}</dt><dd class="whitespace-pre-line break-words">{{ $active->public_note }}</dd></div>@endif
            </dl>
        </div>

        <div class="mt-5 grid gap-4 xl:grid-cols-3">
            <form method="POST" action="{{ route('admin.reports.assignments.progress', [$report, $active]) }}" class="space-y-3 rounded-xl border border-slate-200 p-4">
                @csrf
                <input type="hidden" name="assignment_revision" value="{{ $w['assignmentRevision'] }}">
                <h3 class="font-extrabold">{{ __('multi_admin.assignments.progress') }}</h3>
                <label for="progress-status" class="block text-sm font-semibold">{{ __('multi_admin.assignments.progress_status') }}</label>
                <select id="progress-status" name="progress_status" required class="{{ $input }}">
                    <option value="in_progress">{{ __('multi_admin.assignments.statuses.in_progress') }}</option>
                    <option value="completed">{{ __('multi_admin.assignments.statuses.completed') }}</option>
                </select>
                <label for="progress-note" class="block text-sm font-semibold">{{ __('multi_admin.assignments.progress_note') }}</label>
                <textarea id="progress-note" name="note" rows="3" minlength="10" maxlength="2000" required class="{{ $input }}"></textarea>
                <label class="flex min-h-11 items-start gap-3 text-sm"><input type="checkbox" name="visible_to_citizen" value="1" class="mt-1 h-5 w-5"> <span>{{ __('multi_admin.assignments.visible_to_citizen') }}</span></label>
                <button type="submit" class="{{ $primary }}">{{ __('multi_admin.assignments.save_progress') }}</button>
            </form>

            <form method="POST" action="{{ route('admin.reports.assignments.reassign', [$report, $active]) }}" class="space-y-3 rounded-xl border border-slate-200 p-4">
                @csrf
                <input type="hidden" name="assignment_revision" value="{{ $w['assignmentRevision'] }}">
                <h3 class="font-extrabold">{{ __('multi_admin.assignments.reassign') }}</h3>
                @include('admin.reports.partials._organization_select', ['id' => 'reassign-organization', 'exclude' => $active->organization?->uuid])
                <label for="reassign-reason" class="block text-sm font-semibold">{{ __('multi_admin.assignments.reassign_reason') }}</label>
                <textarea id="reassign-reason" name="reason" rows="3" minlength="10" maxlength="2000" required class="{{ $input }}"></textarea>
                <label for="reassign-public" class="block text-sm font-semibold">{{ __('multi_admin.assignments.public_note_optional') }}</label>
                <input id="reassign-public" name="public_note" maxlength="500" class="{{ $input }}">
                <button type="submit" class="{{ $secondary }}">{{ __('multi_admin.assignments.reassign_confirm') }}</button>
            </form>

            <form method="POST" action="{{ route('admin.reports.assignments.cancel', [$report, $active]) }}" class="space-y-3 rounded-xl border border-red-100 p-4">
                @csrf
                <input type="hidden" name="assignment_revision" value="{{ $w['assignmentRevision'] }}">
                <h3 class="font-extrabold">{{ __('multi_admin.assignments.cancel') }}</h3>
                <label for="cancel-assignment-reason" class="block text-sm font-semibold">{{ __('multi_admin.common.reason') }}</label>
                <textarea id="cancel-assignment-reason" name="reason" rows="3" minlength="10" maxlength="2000" required class="{{ $input }}"></textarea>
                <button type="submit" class="{{ $danger }}">{{ __('multi_admin.assignments.cancel_confirm') }}</button>
            </form>
        </div>
    @elseif ($w['canAssign'])
        <form method="POST" action="{{ route('admin.reports.assignments.store', $report) }}" class="mt-5 space-y-4 rounded-xl border border-teal-200 bg-[#f4f9f6] p-5" data-assign-form>
            @csrf
            <input type="hidden" name="assignment_revision" value="{{ $w['assignmentRevision'] }}">
            <h3 class="text-lg font-extrabold">{{ __('multi_admin.assignments.assign') }}</h3>
            @include('admin.reports.partials._organization_select', ['id' => 'assign-organization', 'exclude' => null])
            <div>
                <label for="assign-reason" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.assignments.reason') }}</label>
                <textarea id="assign-reason" name="reason" rows="3" minlength="10" maxlength="2000" required class="{{ $input }}">{{ old('reason') }}</textarea>
                @error('reason')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label for="assign-instructions" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.assignments.instructions_optional') }}</label>
                    <textarea id="assign-instructions" name="instructions" rows="3" maxlength="2000" class="{{ $input }}">{{ old('instructions') }}</textarea>
                </div>
                <div>
                    <label for="assign-public" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.assignments.public_note_optional') }}</label>
                    <textarea id="assign-public" name="public_note" rows="3" maxlength="500" aria-describedby="assign-public-help" class="{{ $input }}">{{ old('public_note') }}</textarea>
                    <p id="assign-public-help" class="mt-2 text-xs text-slate-500">{{ __('multi_admin.assignments.public_note_help') }}</p>
                </div>
            </div>
            <p class="rounded-lg bg-white p-3 text-xs leading-5 text-slate-600">{{ __('multi_admin.assignments.disclosure_notice') }}</p>
            <button type="submit" class="{{ $primary }}">{{ __('multi_admin.assignments.assign_confirm') }}</button>
        </form>
    @else
        <p class="mt-5 rounded-xl bg-slate-50 px-4 py-4 text-sm text-slate-600">{{ __('multi_admin.assignments.not_eligible') }}</p>
    @endif

    <h3 class="mt-6 font-extrabold">{{ __('multi_admin.assignments.history') }}</h3>
    <ol class="mt-3 space-y-3">
        @forelse ($w['assignments'] as $assignment)
            <li class="rounded-xl border border-slate-200 p-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="font-bold break-words">{{ $assignment->organization?->displayName() }}</p>
                    <span class="rounded-full border px-3 py-1 text-xs font-bold {{ $badge($assignment->status) }}">{{ __('multi_admin.assignments.statuses.'.$assignment->status) }}</span>
                </div>
                <p class="mt-1 text-xs text-slate-500">{{ $when($assignment->assigned_at) }} &middot; {{ $assignment->assigner?->name ?? __('multi_admin.common.former_admin') }}@if ($assignment->ended_at) &middot; {{ __('multi_admin.assignments.ended', ['date' => $when($assignment->ended_at)]) }}@endif</p>
                <ul class="mt-3 space-y-2 border-l-2 border-slate-200 pl-4 text-sm">
                    @foreach ($assignment->events as $event)
                        <li>
                            <span class="font-semibold">{{ __('multi_admin.assignments.event_types.'.$event->type) }}</span>
                            <span class="text-xs text-slate-500">&middot; {{ $when($event->created_at) }} &middot; {{ $event->actor?->name ?? __('multi_admin.common.former_admin') }}@if ($event->visible_to_citizen) &middot; {{ __('multi_admin.assignments.shown_to_citizen') }}@endif</span>
                            <p class="whitespace-pre-line break-words text-slate-700">{{ $event->note }}</p>
                        </li>
                    @endforeach
                </ul>
            </li>
        @empty
            <li class="rounded-xl bg-slate-50 px-4 py-4 text-sm text-slate-600">{{ __('multi_admin.assignments.empty') }}</li>
        @endforelse
    </ol>
</section>

{{-- Structured review decisions --}}
<section id="review-decisions" class="scroll-mt-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="decisions-heading">
    <h2 id="decisions-heading" class="text-xl font-extrabold">{{ __('multi_admin.decisions.heading') }}</h2>
    <p class="mt-2 text-sm text-slate-600">{{ __('multi_admin.decisions.intro') }}</p>
    <ul class="mt-4 space-y-3">
        @forelse ($w['decisions'] as $decision)
            <li class="rounded-xl border border-slate-200 p-4 text-sm">
                <p class="font-bold">{{ \App\Enums\ReportStatus::tryFrom($decision->decision)?->label() ?? $decision->decision }}@if ($decision->rejection_category) &middot; {{ __('multi_admin.rejection_categories.'.$decision->rejection_category) }}@endif</p>
                <p class="mt-1 text-xs text-slate-500">{{ $when($decision->created_at) }} &middot; {{ $decision->admin?->name ?? __('multi_admin.common.former_admin') }}</p>
                @if ($decision->internal_note)<p class="mt-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-amber-950"><strong>{{ __('multi_admin.common.internal_note') }}:</strong> {{ $decision->internal_note }}</p>@endif
            </li>
        @empty
            <li class="rounded-xl bg-slate-50 px-4 py-4 text-sm text-slate-600">{{ __('multi_admin.decisions.empty') }}</li>
        @endforelse
    </ul>
</section>

{{-- Report-level audit history --}}
<details id="audit-history" class="group scroll-mt-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
    <summary class="flex min-h-11 cursor-pointer items-center justify-between gap-3 text-xl font-extrabold focus:outline-none focus:ring-2 focus:ring-[#07655d]">
        <span>{{ __('multi_admin.audit.heading') }}</span>
        <span class="text-sm font-semibold text-slate-500">{{ __('multi_admin.audit.count', ['count' => $w['auditEvents']->count()]) }}</span>
    </summary>
    <div class="mt-4 overflow-x-auto">
        <table class="min-w-full text-left text-sm">
            <thead class="border-b border-slate-200 text-xs uppercase text-slate-500">
                <tr><th scope="col" class="py-2 pr-4">{{ __('multi_admin.audit.when') }}</th><th scope="col" class="py-2 pr-4">{{ __('multi_admin.audit.admin') }}</th><th scope="col" class="py-2 pr-4">{{ __('multi_admin.audit.action') }}</th><th scope="col" class="py-2">{{ __('multi_admin.audit.reason') }}</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($w['auditEvents'] as $event)
                    <tr class="align-top">
                        <td class="whitespace-nowrap py-3 pr-4">{{ $when($event->created_at) }}</td>
                        <td class="py-3 pr-4">{{ $event->actor?->name ?? __('multi_admin.common.former_admin') }}</td>
                        <td class="py-3 pr-4">{{ \Illuminate\Support\Facades\Lang::has('admin.audit.actions.'.$event->action) ? __('admin.audit.actions.'.$event->action) : $event->action }}</td>
                        <td class="max-w-md whitespace-pre-line break-words py-3">{{ $event->reason ?: '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-4 text-slate-600">{{ __('multi_admin.audit.empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <a href="{{ route('admin.audit.index', ['search' => $report->reference]) }}" class="mt-4 inline-block text-sm font-bold text-[#07655d] underline">{{ __('multi_admin.audit.open_full') }}</a>
</details>
