@php
    $cw = $citizenWorkflow ?? ['evidenceRequests' => collect(), 'canRespond' => false, 'assignment' => null];
    $date = static fn ($value) => $value?->copy()->timezone('Asia/Dhaka')->translatedFormat('d M Y') ?? '';
@endphp

@if ($cw['evidenceRequests']->isNotEmpty())
    <section id="evidence-requests" class="scroll-mt-6 rounded-3xl border border-amber-200 bg-white p-5 shadow-sm sm:p-8" aria-labelledby="citizen-requests-heading" data-citizen-evidence-requests>
        <h2 id="citizen-requests-heading" class="text-2xl font-extrabold text-[#102f3a]">{{ __('multi_admin.citizen.requests_heading') }}</h2>
        <p class="mt-3 max-w-3xl leading-7 text-slate-700">{{ __('multi_admin.citizen.requests_intro') }}</p>
        <div class="mt-6 space-y-5">
            @foreach ($cw['evidenceRequests'] as $request)
                <article class="rounded-2xl border {{ $request['is_open'] ? 'border-amber-300 bg-[#fffbeb]' : 'border-slate-200 bg-white' }} p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <h3 class="break-words text-lg font-bold leading-7 text-[#102f3a]">{{ $request['title'] }}</h3>
                        <span class="rounded-full border border-slate-300 bg-white px-3 py-1 text-sm font-bold text-slate-800">{{ __('multi_admin.citizen.request_statuses.'.$request['status']) }}</span>
                    </div>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ __('multi_admin.citizen.requested_on', ['date' => $date($request['requested_at'])]) }}
                        @if ($request['due_date']) &middot; {{ __('multi_admin.citizen.respond_by', ['date' => $date($request['due_date'])]) }} @endif
                    </p>
                    <p class="mt-3 whitespace-pre-line break-words leading-7 text-slate-800">{{ $request['instructions'] }}</p>

                    @if ($request['responded_at'])
                        <div class="mt-4 rounded-xl border border-[#bfe2d6] bg-[#eff7f2] p-4 leading-7 text-slate-800">
                            <p class="font-bold">{{ __('multi_admin.citizen.your_response', ['date' => $date($request['responded_at'])]) }}</p>
                            @if ($request['response_text'])<p class="mt-1 whitespace-pre-line break-words">{{ $request['response_text'] }}</p>@endif
                            <p class="mt-1 text-sm">{{ __('multi_admin.citizen.files_added', ['count' => $request['response_evidence_count']]) }}</p>
                        </div>
                    @endif

                    @if ($request['is_open'] && $cw['canRespond'])
                        <div class="mt-5 space-y-4">
                            <p class="leading-7 text-slate-700">{{ __('multi_admin.citizen.upload_hint') }}</p>
                            <a href="{{ route('evidence.index', $report) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-[#07655d] bg-white px-5 py-3 font-bold text-[#07655d] hover:bg-[#eff7f2]">{{ __('multi_admin.citizen.upload_evidence') }}</a>
                            <form method="POST" action="{{ route('reports.evidence-requests.respond', [$report, $request['uuid']]) }}" class="space-y-3" data-evidence-response-form>
                                @csrf
                                <input type="hidden" name="version" value="{{ $request['version'] }}">
                                <label for="response-{{ $request['uuid'] }}" class="block font-bold text-[#102f3a]">{{ __('multi_admin.citizen.response_label') }}</label>
                                <textarea id="response-{{ $request['uuid'] }}" name="response_text" rows="4" maxlength="2000" aria-describedby="response-help-{{ $request['uuid'] }}" class="block w-full rounded-2xl border border-slate-400 bg-white p-4 text-base leading-7">{{ is_string(old('response_text')) ? old('response_text') : '' }}</textarea>
                                <p id="response-help-{{ $request['uuid'] }}" class="text-sm leading-6 text-slate-600">{{ __('multi_admin.citizen.response_help') }}</p>
                                @error('response_text')<p class="font-semibold text-rose-800" role="alert">{{ $message }}</p>@enderror
                                <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-[#07655d] px-5 py-3 font-bold text-white hover:bg-[#054f49]">{{ $request['responded_at'] ? __('multi_admin.citizen.update_response') : __('multi_admin.citizen.submit_response') }}</button>
                            </form>
                        </div>
                    @endif
                </article>
            @endforeach
        </div>
    </section>
@endif

@if ($cw['assignment'])
    @php $assignment = $cw['assignment']; @endphp
    <section class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8" aria-labelledby="citizen-assignment-heading" data-citizen-assignment>
        <h2 id="citizen-assignment-heading" class="text-2xl font-extrabold text-[#102f3a]">{{ __('multi_admin.citizen.assignment_heading') }}</h2>
        <p class="mt-3 max-w-3xl leading-7 text-slate-700">{{ __('multi_admin.citizen.assignment_intro') }}</p>
        <dl class="mt-5 grid gap-5 sm:grid-cols-3">
            <div><dt class="text-sm font-semibold text-slate-600">{{ __('multi_admin.citizen.organization') }}</dt><dd class="mt-1 break-words font-bold text-[#102f3a]">{{ $assignment['organization'] }}</dd></div>
            <div><dt class="text-sm font-semibold text-slate-600">{{ __('multi_admin.citizen.assigned_on') }}</dt><dd class="mt-1 font-semibold">{{ $date($assignment['assigned_at']) }}</dd></div>
            <div><dt class="text-sm font-semibold text-slate-600">{{ __('multi_admin.citizen.assignment_status') }}</dt><dd class="mt-1 font-semibold">{{ __('multi_admin.assignments.statuses.'.$assignment['status']) }}</dd></div>
        </dl>
        @if ($assignment['public_note'])
            <p class="mt-4 whitespace-pre-line break-words rounded-xl border border-[#bfe2d6] bg-[#eff7f2] p-4 leading-7">{{ $assignment['public_note'] }}</p>
        @endif
        @if ($assignment['updates']->isNotEmpty())
            <h3 class="mt-6 text-lg font-bold text-[#102f3a]">{{ __('multi_admin.citizen.updates') }}</h3>
            <ol class="mt-3 space-y-3 border-l-2 border-[#cce3d8] pl-4">
                @foreach ($assignment['updates'] as $update)
                    <li><p class="text-sm text-slate-600">{{ $date($update['created_at']) }} &middot; {{ __('multi_admin.assignments.statuses.'.$update['status']) }}</p><p class="whitespace-pre-line break-words leading-7 text-slate-800">{{ $update['note'] }}</p></li>
                @endforeach
            </ol>
        @endif
        <p class="mt-5 text-sm leading-6 text-slate-600">{{ __('multi_admin.citizen.assignment_privacy') }}</p>
    </section>
@endif
