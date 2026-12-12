@extends('layouts.admin')

@use('App\Enums\CitizenVerificationStatus', 'S')

@section('title', __('verification.admin.review_title').' — Truth Uncovered')

@section('content')
<div class="space-y-6">
    <a href="{{ route('admin.citizen-verification.index') }}" class="text-sm font-bold text-[#07655d] hover:underline">&larr; {{ __('verification.admin.back') }}</a>

    <header class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-3xl font-extrabold tracking-tight">{{ __('verification.admin.review_title') }}</h1>
            <p class="mt-1 font-mono text-sm text-slate-500">{{ $item->public_reference }}</p>
        </div>
        <span class="rounded-full border px-4 py-1.5 text-sm font-bold {{ $item->status->badgeClasses() }}">{{ $item->status->label() }}</span>
    </header>

    @if (session('status'))
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-900" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-semibold text-rose-900" role="alert">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
    @endif

    <div class="grid items-start gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            {{-- Protected document --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="flex items-center gap-2 text-lg font-bold">🔒 {{ __('verification.admin.protected_document') }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ __('verification.admin.protected_help') }}</p>

                @if ($documentAvailable)
                    <button type="button" data-viewer-open class="mt-4 w-full rounded-xl border border-slate-300 bg-slate-50 px-5 py-3 text-sm font-bold hover:bg-slate-100">
                        {{ __('verification.admin.view_document') }}
                    </button>
                    <div data-viewer class="mt-4 hidden" aria-live="polite">
                        <div class="mb-3 flex flex-wrap gap-2" role="toolbar" aria-label="{{ __('verification.admin.viewer_tools') }}">
                            @foreach (['fit' => 'viewer_fit', 'in' => 'viewer_zoom_in', 'out' => 'viewer_zoom_out', 'reset' => 'viewer_reset', 'rotate' => 'viewer_rotate', 'close' => 'viewer_close'] as $action => $label)
                                <button type="button" data-viewer-action="{{ $action }}" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-bold hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-[#07655d]">{{ __('verification.admin.'.$label) }}</button>
                            @endforeach
                        </div>
                        <div class="relative h-[60vh] overflow-auto rounded-xl bg-slate-900" oncontextmenu="return false">
                            <p data-viewer-loading class="p-6 text-sm text-white">{{ __('verification.admin.viewer_loading') }}</p>
                            <p data-viewer-error class="hidden p-6 text-sm text-rose-200">{{ __('verification.admin.viewer_error') }}</p>
                            <img data-viewer-image alt="{{ __('verification.admin.viewer_alt') }}" draggable="false" class="mx-auto hidden origin-center select-none transition-transform motion-reduce:transition-none">
                            <div class="pointer-events-none absolute inset-x-0 bottom-0 bg-black/50 px-3 py-1 text-center text-xs font-bold text-white">
                                {{ __('verification.admin.viewer_watermark', ['email' => auth()->user()->email, 'time' => now()->format('Y-m-d H:i')]) }}
                            </div>
                        </div>
                    </div>
                @else
                    <p class="mt-4 rounded-xl bg-slate-50 p-4 text-sm text-slate-600">{{ __('verification.admin.document_unavailable') }}</p>
                @endif
            </section>

            {{-- Decisions --}}
            @if ($item->status === S::Pending)
                <form method="POST" action="{{ route('admin.citizen-verification.start-review', $item) }}" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    @csrf
                    <input type="hidden" name="version" value="{{ $item->version }}">
                    <p class="text-sm text-slate-600">{{ __('verification.admin.start_help') }}</p>
                    <button type="submit" class="mt-4 rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054f49]">{{ __('verification.admin.start_review') }}</button>
                </form>
            @endif

            @if ($item->status === S::UnderReview)
                <form method="POST" action="{{ route('admin.citizen-verification.approve', $item) }}" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    @csrf
                    <input type="hidden" name="version" value="{{ $item->version }}">
                    <h2 class="text-lg font-bold">{{ __('verification.admin.checklist') }}</h2>
                    <fieldset class="space-y-2">
                        <legend class="sr-only">{{ __('verification.admin.checklist') }}</legend>
                        @foreach ($checklist as $check)
                            <label class="flex items-start gap-3 text-sm"><input type="checkbox" name="checklist[]" value="{{ $check }}" class="mt-1 h-4 w-4 accent-[#07655d]" @checked(in_array($check, old('checklist', []), true))> {{ __('verification.admin.checks.'.$check) }}</label>
                        @endforeach
                    </fieldset>
                    <p class="rounded-xl bg-amber-50 p-3 text-xs text-amber-900">{{ __('verification.admin.visual_limit') }}</p>
                    <div>
                        <label for="approve-note" class="mb-2 block text-sm font-semibold">{{ __('verification.admin.approve_note') }}</label>
                        <textarea id="approve-note" name="note" rows="2" maxlength="1000" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm">{{ old('note') }}</textarea>
                    </div>
                    <label class="flex items-start gap-3 text-sm font-semibold"><input type="checkbox" name="review_confirmed" value="1" class="mt-1 h-4 w-4 accent-[#07655d]"> {{ __('verification.admin.review_confirmed') }}</label>
                    <button type="submit" class="rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054f49]" onclick="return confirm(@js(__('verification.admin.approve_confirm')))">{{ __('verification.admin.approve') }}</button>
                </form>

                <form method="POST" action="{{ route('admin.citizen-verification.reject', $item) }}" class="space-y-4 rounded-2xl border border-rose-200 bg-white p-5 shadow-sm">
                    @csrf
                    <input type="hidden" name="version" value="{{ $item->version }}">
                    <h2 class="text-lg font-bold">{{ __('verification.admin.reject_heading') }}</h2>
                    <div>
                        <label for="reject-reason" class="mb-2 block text-sm font-semibold">{{ __('verification.admin.reject_reason') }}</label>
                        <select id="reject-reason" name="reason" required class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm">
                            <option value="">—</option>
                            @foreach ($reasons as $reason)<option value="{{ $reason }}" @selected(old('reason') === $reason)>{{ __('verification.rejection_reasons.'.$reason) }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label for="reject-feedback" class="mb-2 block text-sm font-semibold">{{ __('verification.admin.citizen_feedback') }}</label>
                        <textarea id="reject-feedback" name="citizen_feedback" rows="2" required minlength="10" maxlength="500" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm" placeholder="{{ __('verification.admin.feedback_placeholder') }}">{{ old('citizen_feedback') }}</textarea>
                    </div>
                    <div>
                        <label for="reject-internal" class="mb-2 block text-sm font-semibold">{{ __('verification.admin.internal_note') }}</label>
                        <textarea id="reject-internal" name="internal_note" rows="2" maxlength="1000" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm">{{ old('internal_note') }}</textarea>
                    </div>
                    <button type="submit" class="rounded-xl border border-rose-300 bg-rose-50 px-5 py-3 text-sm font-bold text-rose-700 hover:bg-rose-100" onclick="return confirm(@js(__('verification.admin.reject_confirm')))">{{ __('verification.admin.reject') }}</button>
                </form>
            @endif

            @if ($item->status === S::Approved)
                <form method="POST" action="{{ route('admin.citizen-verification.revoke', $item) }}" class="space-y-4 rounded-2xl border border-orange-200 bg-white p-5 shadow-sm">
                    @csrf
                    <input type="hidden" name="version" value="{{ $item->version }}">
                    <h2 class="text-lg font-bold">{{ __('verification.admin.revoke_heading') }}</h2>
                    <p class="text-sm text-slate-600">{{ __('verification.admin.revoke_help') }}</p>
                    <div>
                        <label for="revoke-reason" class="mb-2 block text-sm font-semibold">{{ __('verification.admin.revoke_reason') }}</label>
                        <textarea id="revoke-reason" name="reason" rows="3" required minlength="10" maxlength="1000" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm">{{ old('reason') }}</textarea>
                    </div>
                    <label class="flex items-start gap-3 text-sm font-semibold"><input type="checkbox" name="confirm" value="1" class="mt-1 h-4 w-4 accent-[#07655d]"> {{ __('verification.admin.revoke_confirm') }}</label>
                    <button type="submit" class="rounded-xl border border-orange-300 bg-orange-50 px-5 py-3 text-sm font-bold text-orange-800 hover:bg-orange-100">{{ __('verification.admin.revoke') }}</button>
                </form>
            @endif

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-lg font-bold">{{ __('verification.admin.history') }}</h2>
                <ol class="mt-3 space-y-2 text-sm">
                    @foreach ($item->events as $event)
                        <li class="flex flex-wrap justify-between gap-2 rounded-xl bg-slate-50 px-4 py-3">
                            <span><span class="font-semibold">{{ $event->label() }}</span>
                                @if ($event->reason)<span class="block whitespace-pre-line break-words text-xs text-slate-600">{{ $event->reason }}</span>@endif
                            </span>
                            <span class="text-xs text-slate-500">{{ $event->actor?->name ?? __('verification.admin.system') }} · {{ $event->created_at->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}</span>
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>

        <aside class="space-y-6">
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-lg font-bold">{{ __('verification.admin.citizen_info') }}</h2>
                <dl class="mt-4 space-y-3 text-sm">
                    <div><dt class="text-xs text-slate-500">{{ __('verification.admin.registered_name') }}</dt><dd class="break-words font-semibold">{{ $citizen->name }}</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('verification.admin.account_created') }}</dt><dd class="font-semibold">{{ $citizen->created_at?->format('Y-m-d') }}</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('verification.admin.current_badge') }}</dt><dd class="font-semibold">@if ($citizen->isVerifiedCitizen())<x-verified-citizen-badge :user="$citizen" />@else {{ __('verification.statuses.not_verified') }} @endif</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('verification.admin.submitted') }}</dt><dd class="font-semibold">{{ $item->submitted_at->format('Y-m-d H:i') }}</dd></div>
                    @if ($item->document)
                        <div><dt class="text-xs text-slate-500">{{ __('verification.admin.image_meta') }}</dt><dd class="font-semibold">{{ $item->document->mime_type }} · {{ $item->document->width }}×{{ $item->document->height }}</dd></div>
                    @endif
                    @if ($item->rejection_reason)
                        <div><dt class="text-xs text-slate-500">{{ __('verification.admin.reject_reason') }}</dt><dd class="font-semibold">{{ __('verification.rejection_reasons.'.$item->rejection_reason) }}</dd></div>
                    @endif
                </dl>
            </section>
            @if ($previous->isNotEmpty())
                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="text-lg font-bold">{{ __('verification.admin.previous_requests') }}</h2>
                    <ul class="mt-3 space-y-1 text-sm">
                        @foreach ($previous as $old)<li><a href="{{ route('admin.citizen-verification.show', $old) }}" class="font-mono text-[#07655d] hover:underline">{{ $old->public_reference }}</a> · {{ $old->status->label() }}</li>@endforeach
                    </ul>
                </section>
            @endif
            <p class="rounded-2xl bg-slate-50 p-4 text-xs leading-5 text-slate-600">{{ __('verification.admin.separation_note') }}</p>
        </aside>
    </div>
</div>

@if ($documentAvailable)
<script>
    (() => {
        const openButton = document.querySelector('[data-viewer-open]');
        const viewer = document.querySelector('[data-viewer]');
        const image = viewer.querySelector('[data-viewer-image]');
        const loading = viewer.querySelector('[data-viewer-loading]');
        const errorText = viewer.querySelector('[data-viewer-error]');
        const source = @js(route('admin.citizen-verification.document', $item));
        let scale = 1, rotation = 0, objectUrl = null;
        const apply = () => { image.style.transform = `rotate(${rotation}deg) scale(${scale})`; };

        // The image is fetched only when the admin clicks; never cached, never in localStorage.
        openButton.addEventListener('click', async () => {
            viewer.classList.remove('hidden');
            openButton.classList.add('hidden');
            try {
                const response = await fetch(source, { credentials: 'same-origin', cache: 'no-store' });
                if (!response.ok) throw new Error('unavailable');
                objectUrl = URL.createObjectURL(await response.blob());
                image.src = objectUrl;
                image.classList.remove('hidden');
                loading.classList.add('hidden');
                image.style.maxWidth = '100%';
            } catch (e) {
                loading.classList.add('hidden');
                errorText.classList.remove('hidden');
            }
        });

        viewer.querySelectorAll('[data-viewer-action]').forEach((button) => button.addEventListener('click', () => {
            const action = button.dataset.viewerAction;
            if (action === 'in') scale = Math.min(scale + 0.25, 4);
            if (action === 'out') scale = Math.max(scale - 0.25, 0.25);
            if (action === 'reset') { scale = 1; rotation = 0; }
            if (action === 'fit') { scale = 1; image.style.maxWidth = '100%'; }
            if (action === 'rotate') rotation = (rotation + 90) % 360;
            if (action === 'close') {
                if (objectUrl) URL.revokeObjectURL(objectUrl);
                objectUrl = null; image.removeAttribute('src'); image.classList.add('hidden');
                viewer.classList.add('hidden'); openButton.classList.remove('hidden');
                loading.classList.remove('hidden'); errorText.classList.add('hidden');
                scale = 1; rotation = 0;
            }
            apply();
        }));
        window.addEventListener('pagehide', () => { if (objectUrl) URL.revokeObjectURL(objectUrl); });
    })();
</script>
@endif
@endsection
