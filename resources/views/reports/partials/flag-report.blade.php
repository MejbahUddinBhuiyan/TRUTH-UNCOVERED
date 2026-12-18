@php
    $targetReport = $report instanceof \App\Models\Report ? $report : ($report->report ?? null);
    $flagService = app(\App\Services\Moderation\ReportFlagService::class);
    $offenderService = app(\App\Services\Moderation\RepeatOffenderService::class);
    $eligibleForFlagging = $targetReport !== null && $flagService->isEligibleForFlagging($targetReport);
    $currentUser = auth()->user();
    $flagStatus = ($eligibleForFlagging && $currentUser) ? $flagService->flagStatusFor($targetReport, $currentUser) : null;
    $activeRestriction = $currentUser ? $offenderService->activeFlaggingRestriction($currentUser) : null;
    $shouldStartOpen = session('flag_error') || $errors->has('reason') || $errors->has('additional_details');
    $referenceLabel = $report->reference ?? $targetReport?->reference ?? $targetReport?->uuid;
    $reportTitle = $report->title ?? $targetReport?->title ?? '';
@endphp

@if ($eligibleForFlagging)
    <section
        id="flag-report-section"
        class="mt-8 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"
        data-moderation-flag-widget
    >
        @if (session('flag_status'))
            <div
                class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-900"
                role="status"
            >
                {{ session('flag_status') }}
            </div>
        @endif

        @if (session('flag_error'))
            <div
                class="mb-4 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm font-semibold text-rose-900"
                role="alert"
            >
                {{ session('flag_error') }}
            </div>
        @endif

        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-start gap-3">
                <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#f1f8f4] text-[#07655d]" aria-hidden="true">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 21V5m0 0h11l-1.5 4L15 13H4" />
                    </svg>
                </span>
                <div>
                    <h3 class="text-base font-bold text-[#102f3a]">
                        {{ __('moderation.citizen.flag_button') }}
                    </h3>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ __('moderation.citizen.modal_subtitle') }}
                    </p>
                </div>
            </div>

            @guest
                <a
                    href="{{ route('login') }}"
                    class="inline-flex items-center rounded-xl border border-[#07655d] bg-white px-4 py-2.5 text-sm font-bold text-[#07655d] transition hover:bg-[#f1f8f4]"
                >
                    {{ __('moderation.citizen.login_cta') }}
                </a>
            @else
                @if ($targetReport->user_id === $currentUser->id)
                    <span class="rounded-xl bg-slate-100 px-4 py-2 text-xs font-semibold text-slate-600">
                        {{ __('moderation.citizen.own_report_notice') }}
                    </span>
                @elseif ($flagStatus && $flagStatus['has_flagged'])
                    <span class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-2 text-xs font-bold text-amber-900">
                        {{ __('moderation.citizen.already_flagged') }}
                    </span>
                @elseif ($activeRestriction)
                    <span class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-2 text-xs font-semibold text-rose-900">
                        {{ __('moderation.citizen.flagging_restricted_banner', [
                            'until' => $activeRestriction->expires_at?->locale(app()->getLocale())->translatedFormat('d M Y, H:i') ?? '—',
                        ]) }}
                    </span>
                @else
                    <button
                        type="button"
                        data-open-flag-modal
                        aria-expanded="{{ $shouldStartOpen ? 'true' : 'false' }}"
                        aria-controls="flag-report-panel"
                        class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold text-[#102f3a] transition hover:border-[#07655d] hover:text-[#07655d]"
                    >
                        <svg class="h-4 w-4 text-[#07655d]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 21V5m0 0h11l-1.5 4L15 13H4" />
                        </svg>
                        <span>{{ __('moderation.citizen.flag_button') }}</span>
                    </button>
                @endif
            @endguest
        </div>

        @guest
            <p class="mt-3 text-xs text-slate-500">
                {{ __('moderation.citizen.login_required_notice') }}
            </p>
        @elseif ($targetReport->user_id !== $currentUser->id && ! ($flagStatus && $flagStatus['has_flagged']) && ! $activeRestriction)
            <div
                id="flag-report-panel"
                data-flag-panel
                @if (! $shouldStartOpen) hidden @endif
                class="mt-6 rounded-2xl border border-slate-200 bg-[#f8fbf9] p-6"
            >
                <div class="mb-4 flex items-start justify-between gap-4 border-b border-slate-200 pb-4">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-slate-500">
                            {{ $referenceLabel }}
                        </p>
                        <h4 class="mt-1 text-lg font-extrabold text-[#102f3a]">
                            {{ $reportTitle }}
                        </h4>
                    </div>
                    <button
                        type="button"
                        data-close-flag-modal
                        class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-100"
                    >
                        {{ __('moderation.citizen.cancel') }}
                    </button>
                </div>

                <form
                    method="POST"
                    action="{{ route('reports.flags.store', ['reportIdentifier' => $targetReport->reference ?? $targetReport->uuid]) }}"
                    class="space-y-4"
                >
                    @csrf

                    <div>
                        <label for="flag-reason" class="mb-2 block text-sm font-bold text-[#102f3a]">
                            {{ __('moderation.citizen.reason_label') }}
                        </label>
                        <select
                            id="flag-reason"
                            name="reason"
                            required
                            class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm text-[#102f3a] outline-none focus:border-[#07655d]"
                        >
                            <option value="">{{ __('moderation.citizen.reason_placeholder') }}</option>
                            @foreach (\App\Enums\FlagReason::cases() as $reasonCase)
                                <option value="{{ $reasonCase->value }}" @selected(old('reason') === $reasonCase->value)>
                                    {{ $reasonCase->label() }}
                                </option>
                            @endforeach
                        </select>
                        @error('reason')
                            <p class="mt-1.5 text-sm font-semibold text-rose-700" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="flag-additional-details" class="mb-2 block text-sm font-bold text-[#102f3a]">
                            {{ __('moderation.citizen.details_label') }}
                        </label>
                        <textarea
                            id="flag-additional-details"
                            name="additional_details"
                            rows="4"
                            maxlength="{{ (int) config('moderation.max_details_length', 1000) }}"
                            placeholder="{{ __('moderation.citizen.details_placeholder') }}"
                            data-flag-details
                            class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm text-[#102f3a] outline-none focus:border-[#07655d]"
                        >{{ old('additional_details') }}</textarea>
                        <div class="mt-1 flex items-center justify-between text-xs text-slate-500">
                            <span>{{ __('moderation.citizen.misuse_warning') }}</span>
                            <span class="shrink-0 font-mono" data-flag-counter>
                                {{ mb_strlen((string) old('additional_details', '')) }}/{{ (int) config('moderation.max_details_length', 1000) }}
                            </span>
                        </div>
                        @error('additional_details')
                            <p class="mt-1.5 text-sm font-semibold text-rose-700" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-3.5 text-xs leading-5 text-emerald-950">
                        {{ __('moderation.citizen.privacy_notice') }}
                    </div>

                    <div class="flex flex-wrap items-center gap-3 pt-1">
                        <button
                            type="submit"
                            class="inline-flex items-center justify-center rounded-xl bg-[#07655d] px-6 py-3 text-sm font-bold text-white transition hover:bg-[#054f49]"
                        >
                            {{ __('moderation.citizen.submit') }}
                        </button>
                        <button
                            type="button"
                            data-close-flag-modal
                            class="inline-flex items-center justify-center rounded-xl border border-slate-300 bg-white px-5 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-100"
                        >
                            {{ __('moderation.citizen.cancel') }}
                        </button>
                    </div>
                </form>
            </div>
        @endguest
    </section>

    <script>
        (function () {
            const root = document.querySelector('[data-moderation-flag-widget]');
            if (!root) return;

            const openBtn = root.querySelector('[data-open-flag-modal]');
            const panel = root.querySelector('[data-flag-panel]');
            const closeBtns = root.querySelectorAll('[data-close-flag-modal]');
            const textarea = root.querySelector('[data-flag-details]');
            const counter = root.querySelector('[data-flag-counter]');

            if (openBtn && panel) {
                openBtn.addEventListener('click', () => {
                    const isHidden = panel.hasAttribute('hidden');
                    if (isHidden) {
                        panel.removeAttribute('hidden');
                        openBtn.setAttribute('aria-expanded', 'true');
                    } else {
                        panel.setAttribute('hidden', 'hidden');
                        openBtn.setAttribute('aria-expanded', 'false');
                    }
                });

                closeBtns.forEach((btn) => {
                    btn.addEventListener('click', () => {
                        panel.setAttribute('hidden', 'hidden');
                        openBtn.setAttribute('aria-expanded', 'false');
                    });
                });
            }

            if (textarea && counter) {
                const max = textarea.getAttribute('maxlength') || 1000;
                const updateCounter = () => {
                    counter.textContent = `${textarea.value.length}/${max}`;
                };
                textarea.addEventListener('input', updateCounter);
                updateCounter();
            }
        })();
    </script>
@endif
