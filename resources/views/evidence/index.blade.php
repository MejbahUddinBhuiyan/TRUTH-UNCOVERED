@extends('layouts.site')

@section('title', __('evidence.page_title_index', [
    'title' => $report->title ?: __('report_making.details.draft_badge'),
]))

@section('content')

<section class="bg-gradient-to-br from-[#f1f8f4] to-[#e3f0e9] py-14">
    <div class="mx-auto max-w-6xl px-5">
        <a
            href="{{ route('reports.show', $report) }}"
            class="inline-flex items-center gap-2 text-sm font-bold text-[#07655d] hover:underline"
        >
            &larr; {{ __('evidence.actions.back_to_report') }}
        </a>

        <p class="mt-6 text-xs font-extrabold uppercase tracking-[0.2em] text-[#b57b3b]">
            {{ __('evidence.eyebrow') }}
        </p>

        <h1 class="mt-3 text-3xl font-extrabold leading-tight text-[#102f3a] sm:text-5xl">
            {{ __('evidence.index_heading') }}
        </h1>

        <p class="mt-4 max-w-3xl text-base leading-7 text-slate-600">
            {{ __('evidence.index_intro') }}
        </p>

        <div class="mt-5 flex flex-wrap items-center gap-3 text-sm text-slate-600">
            @include('reports.partials._status-badge', ['status' => $report->status])
            <span class="font-semibold text-[#102f3a]">
                {{ $report->title ?: __('report_making.details.draft_badge') }}
            </span>
            <span class="font-mono text-xs">
                {{ $report->reference ?? __('report_making.list.not_submitted_ref') }}
            </span>
        </div>
    </div>
</section>

<section class="mx-auto max-w-6xl space-y-8 px-5 py-10">
    @if (session('status'))
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-900" role="status">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-semibold text-rose-900" role="alert">
            <ul class="list-disc space-y-1 pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid items-start gap-8 lg:grid-cols-3">
        {{-- Evidence list --}}
        <div class="space-y-4 lg:col-span-2">
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-extrabold text-[#102f3a]">
                    {{ __('evidence.list.heading') }}
                </h2>
                <span class="text-sm font-semibold text-slate-500">
                    {{ __('evidence.list.count', ['count' => $items->count(), 'max' => $maxItems]) }}
                </span>
            </div>

            @forelse ($items as $item)
                <article class="flex flex-col gap-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0 space-y-2">
                        <div class="flex flex-wrap items-center gap-2">
                            @include('evidence.partials._kind-badge', ['kind' => $item->kind])
                            @if ($item->hasWatermarkCopy())
                                <span class="rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-800">
                                    {{ __('evidence.list.watermarked') }}
                                </span>
                            @endif
                        </div>

                        <h3 class="break-words text-base font-extrabold text-[#102f3a]">
                            {{ $item->original_name }}
                        </h3>

                        @if ($item->description)
                            <p class="break-words text-sm text-slate-600">{{ $item->description }}</p>
                        @endif

                        <p class="text-xs text-slate-500">
                            {{ $item->humanSize() }}
                            &middot;
                            {{ $item->created_at->copy()->timezone('Asia/Dhaka')->locale(app()->getLocale())->translatedFormat('d F Y, H:i') }}
                            &middot;
                            <span class="font-mono">SHA-256 {{ substr($item->sha256, 0, 12) }}…</span>
                        </p>
                    </div>

                    <a
                        href="{{ route('evidence.show', $item) }}"
                        class="shrink-0 rounded-xl border border-[#07655d] bg-[#eff7f2] px-5 py-2.5 text-center text-sm font-bold text-[#07655d] hover:bg-[#e0efe8]"
                    >
                        {{ __('evidence.actions.open') }}
                    </a>
                </article>
            @empty
                <div class="rounded-3xl border border-dashed border-slate-300 bg-white p-10 text-center">
                    <p class="text-base font-bold text-[#102f3a]">{{ __('evidence.list.empty_heading') }}</p>
                    <p class="mt-2 text-sm text-slate-500">{{ __('evidence.list.empty_text') }}</p>
                </div>
            @endforelse
        </div>

        {{-- Upload form + security notes --}}
        <aside class="space-y-6">
            @if ($canUpload)
                <form
                    method="POST"
                    action="{{ route('evidence.store', $report) }}"
                    enctype="multipart/form-data"
                    class="space-y-5 rounded-3xl border border-slate-200 bg-white p-7 shadow-sm"
                    onsubmit="this.querySelector('button[type=submit]').disabled = true"
                >
                    @csrf
                    <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">

                    <h2 class="text-lg font-extrabold text-[#102f3a]">{{ __('evidence.form.heading') }}</h2>

                    <div>
                        <label for="evidence-file" class="block text-sm font-bold text-[#102f3a]">
                            {{ __('evidence.form.file') }}
                        </label>
                        <input
                            id="evidence-file"
                            type="file"
                            name="file"
                            required
                            accept="{{ $accept }}"
                            class="mt-2 block w-full rounded-xl border border-slate-300 bg-white text-sm file:mr-4 file:rounded-lg file:border-0 file:bg-[#07655d] file:px-4 file:py-2.5 file:text-sm file:font-bold file:text-white"
                        >
                        <p class="mt-2 text-xs leading-5 text-slate-500">
                            {{ __('evidence.form.limits', [
                                'image' => $limits['image'] ?? 0,
                                'document' => $limits['document'] ?? 0,
                                'video' => $limits['video'] ?? 0,
                            ]) }}
                        </p>
                    </div>

                    <div>
                        <label for="evidence-description" class="block text-sm font-bold text-[#102f3a]">
                            {{ __('evidence.form.description') }}
                        </label>
                        <textarea
                            id="evidence-description"
                            name="description"
                            rows="3"
                            maxlength="500"
                            placeholder="{{ __('evidence.form.description_placeholder') }}"
                            class="mt-2 block w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-[#07655d] focus:outline-none focus:ring-2 focus:ring-[#07655d]/20"
                        >{{ old('description') }}</textarea>
                    </div>

                    <button
                        type="submit"
                        class="w-full rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054f49] disabled:cursor-wait disabled:opacity-60"
                    >
                        {{ __('evidence.form.submit') }}
                    </button>
                </form>
            @else
                <div class="rounded-3xl border border-amber-200 bg-amber-50 p-6 text-sm leading-6 text-amber-900">
                    {{ $isOpen ? __('evidence.form.owner_only') : __('evidence.errors.report_closed') }}
                </div>
            @endif

            <div class="rounded-3xl border border-slate-200 bg-white p-7 shadow-sm">
                <h2 class="text-lg font-extrabold text-[#102f3a]">{{ __('evidence.security.heading') }}</h2>
                <ul class="mt-4 space-y-3 text-sm leading-6 text-slate-600">
                    <li>🔒 {{ __('evidence.security.encrypted') }}</li>
                    <li>🖼️ {{ __('evidence.security.watermark') }}</li>
                    <li>📍 {{ __('evidence.security.metadata') }}</li>
                    <li>🧾 {{ __('evidence.security.custody') }}</li>
                </ul>
            </div>
        </aside>
    </div>
</section>

@endsection
