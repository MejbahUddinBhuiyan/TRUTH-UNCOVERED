@extends('layouts.site')

@section('title', __('verification.create.page_title'))

@section('content')
<section class="bg-gradient-to-br from-[#f1f8f4] to-[#e3f0e9] py-14">
    <div class="mx-auto max-w-4xl px-5">
        <a href="{{ route('citizen.verification.index') }}" class="text-sm font-bold text-[#07655d] hover:underline">&larr; {{ __('verification.create.back') }}</a>
        <h1 class="mt-6 text-3xl font-extrabold leading-tight text-[#102f3a] sm:text-4xl">{{ __('verification.create.heading') }}</h1>
        <p class="mt-3 max-w-3xl text-base leading-7 text-[#526873]">{{ __('verification.create.intro') }}</p>
    </div>
</section>

<section class="mx-auto max-w-4xl px-5 py-10">
    @if ($errors->any())
        <div class="mb-6 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-semibold text-rose-900" role="alert">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    <div class="grid items-start gap-6 lg:grid-cols-5">
        <form method="POST" action="{{ route('citizen.verification.store') }}" enctype="multipart/form-data"
              class="space-y-6 rounded-3xl border border-[#dce7e4] bg-white p-7 shadow-sm lg:col-span-3" data-nid-form>
            @csrf

            <ul class="space-y-2 rounded-2xl bg-[#f5f9f6] p-5 text-sm text-[#102f3a]">
                @foreach (__('verification.create.benefits') as $benefit)
                    <li class="flex gap-2"><span class="text-[#07655d]" aria-hidden="true">✓</span>{{ $benefit }}</li>
                @endforeach
            </ul>

            <div>
                <label for="nid_image" class="block text-sm font-bold text-[#102f3a]">{{ __('verification.create.upload_label') }}</label>
                <div class="mt-2 rounded-2xl border-2 border-dashed border-[#dce7e4] p-6 text-center">
                    <img data-nid-preview alt="{{ __('verification.create.preview_alt') }}" class="mx-auto mb-4 hidden max-h-64 rounded-xl border border-[#dce7e4]">
                    <input id="nid_image" name="nid_image" type="file" required accept="{{ $accept }}" data-nid-input
                           aria-describedby="nid-help"
                           class="block w-full text-sm file:mr-4 file:rounded-lg file:border-0 file:bg-[#07655d] file:px-4 file:py-2.5 file:text-sm file:font-bold file:text-white">
                    <p id="nid-help" class="mt-3 text-xs text-[#526873]">{{ __('verification.create.upload_help', ['max' => $maxMb]) }}</p>
                </div>
                <ul class="mt-3 list-disc space-y-1 pl-5 text-xs text-[#526873]">
                    @foreach (__('verification.create.quality_tips') as $tip)<li>{{ $tip }}</li>@endforeach
                </ul>
                @error('nid_image')<p class="mt-2 text-xs font-semibold text-rose-700" role="alert">{{ $message }}</p>@enderror
            </div>

            <p class="flex gap-2 rounded-2xl bg-[#f5f9f6] p-4 text-xs leading-5 text-[#526873]">
                <svg viewBox="0 0 24 24" class="mt-0.5 h-4 w-4 shrink-0 text-[#07655d]" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                {{ __('verification.create.never_public') }}
            </p>

            <label class="flex items-start gap-3 text-sm text-[#102f3a]">
                <input type="checkbox" name="consent" value="1" required @checked(old('consent')) class="mt-1 h-4 w-4 accent-[#07655d]">
                <span>{{ __('verification.create.consent') }}</span>
            </label>
            @error('consent')<p class="text-xs font-semibold text-rose-700" role="alert">{{ $message }}</p>@enderror

            <div class="flex flex-wrap gap-3">
                <button type="submit" data-nid-submit class="rounded-xl bg-[#07655d] px-6 py-3 text-sm font-bold text-white hover:bg-[#054f49] disabled:cursor-wait disabled:opacity-60">
                    {{ __('verification.create.submit') }}
                </button>
                <a href="{{ route('citizen.verification.index') }}" class="rounded-xl border border-slate-300 px-6 py-3 text-sm font-bold text-slate-700 hover:bg-slate-100">{{ __('verification.create.cancel') }}</a>
            </div>
            <p class="hidden text-sm font-semibold text-[#07655d]" data-nid-uploading role="status">{{ __('verification.create.uploading') }}</p>
        </form>

        <aside class="space-y-4 rounded-3xl border border-[#dce7e4] bg-white p-6 text-sm leading-6 text-[#526873] shadow-sm lg:col-span-2">
            <h2 class="text-lg font-extrabold text-[#102f3a]">{{ __('verification.create.privacy_heading') }}</h2>
            <p><strong class="text-[#102f3a]">{{ __('verification.create.why_title') }}</strong> {{ __('verification.create.why') }}</p>
            <p><strong class="text-[#102f3a]">{{ __('verification.create.who_title') }}</strong> {{ __('verification.create.who') }}</p>
            <p><strong class="text-[#102f3a]">{{ __('verification.create.how_title') }}</strong> {{ __('verification.create.how') }}</p>
            <p><strong class="text-[#102f3a]">{{ __('verification.create.retention_title') }}</strong> {{ __('verification.create.retention', ['days' => $retention['approved'] ?? 30]) }}</p>
            <p><strong class="text-[#102f3a]">{{ __('verification.create.withdraw_title') }}</strong> {{ __('verification.create.withdraw') }}</p>
            <p class="rounded-xl bg-amber-50 p-3 text-xs text-amber-900">{{ __('verification.create.student_notice') }}</p>
        </aside>
    </div>
</section>

<script>
    (() => {
        const form = document.querySelector('[data-nid-form]');
        if (!form) return;
        const input = form.querySelector('[data-nid-input]');
        const preview = form.querySelector('[data-nid-preview]');
        let objectUrl = null;
        // Local-only preview: the image never leaves the browser until submit,
        // and the temporary Blob URL is revoked as soon as it is replaced.
        input.addEventListener('change', () => {
            if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = null; }
            const file = input.files && input.files[0];
            if (!file || !['image/jpeg', 'image/png'].includes(file.type)) { preview.classList.add('hidden'); preview.removeAttribute('src'); return; }
            objectUrl = URL.createObjectURL(file);
            preview.src = objectUrl;
            preview.classList.remove('hidden');
        });
        window.addEventListener('pagehide', () => { if (objectUrl) URL.revokeObjectURL(objectUrl); });
        form.addEventListener('submit', () => {
            form.querySelector('[data-nid-submit]').disabled = true;
            form.querySelector('[data-nid-uploading]').classList.remove('hidden');
        });
    })();
</script>
@endsection
