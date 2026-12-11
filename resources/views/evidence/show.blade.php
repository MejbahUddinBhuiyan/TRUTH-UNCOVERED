@extends('layouts.site')

@section('title', __('evidence.page_title_show', ['name' => $item->original_name]))

@section('content')

<section class="bg-gradient-to-br from-[#f1f8f4] to-[#e3f0e9] py-12">
    <div class="mx-auto max-w-6xl px-5">
        <a
            href="{{ route('evidence.index', $report) }}"
            class="inline-flex items-center gap-2 text-sm font-bold text-[#07655d] hover:underline"
        >
            &larr; {{ __('evidence.actions.back_to_vault') }}
        </a>

        <div class="mt-6 flex flex-wrap items-center gap-2">
            @include('evidence.partials._kind-badge', ['kind' => $item->kind])
        </div>

        <h1 class="mt-4 break-words text-2xl font-extrabold leading-tight text-[#102f3a] sm:text-4xl">
            {{ $item->original_name }}
        </h1>
    </div>
</section>

<section class="mx-auto max-w-6xl space-y-8 px-5 py-10">
    <div class="grid items-start gap-8 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            {{-- Preview --}}
            <div class="rounded-3xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="relative overflow-hidden rounded-2xl bg-slate-900" oncontextmenu="return false">
                    @if ($item->kind === \App\Enums\EvidenceKind::Image)
                        <img
                            src="{{ route('evidence.preview', $item) }}"
                            alt="{{ __('evidence.show.preview_alt') }}"
                            class="mx-auto block max-h-[70vh] w-auto"
                            draggable="false"
                        >
                    @elseif ($item->kind === \App\Enums\EvidenceKind::Video)
                        <video
                            src="{{ route('evidence.preview', $item) }}"
                            controls
                            controlsList="nodownload"
                            disablePictureInPicture
                            preload="metadata"
                            class="mx-auto block max-h-[70vh] w-full"
                        ></video>
                    @else
                        <iframe
                            src="{{ route('evidence.preview', $item) }}"
                            title="{{ __('evidence.show.preview_alt') }}"
                            class="block h-[70vh] w-full bg-white"
                        ></iframe>
                    @endif

                    @include('evidence.partials._viewer-watermark', ['viewer' => $viewer])
                </div>

                <p class="mt-3 text-xs leading-5 text-slate-500">
                    {{ $item->hasWatermarkCopy() ? __('evidence.show.preview_note_copy') : __('evidence.show.preview_note_overlay') }}
                </p>
            </div>

            {{-- Chain of custody --}}
            <section class="rounded-3xl border border-slate-200 bg-white p-7 shadow-sm">
                <h2 class="text-xl font-extrabold text-[#102f3a]">{{ __('evidence.custody.heading') }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ __('evidence.custody.intro') }}</p>

                <ol class="mt-5 space-y-3">
                    @foreach ($item->accessLogs->take(25) as $log)
                        <li class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-slate-50 px-4 py-3 text-sm">
                            <span class="font-bold text-[#102f3a]">{{ $log->action->label() }}</span>
                            <span class="text-slate-600">
                                {{ $log->user?->name ?? __('evidence.custody.system') }}
                                &middot; {{ strtoupper($log->channel) }}
                                &middot; {{ $log->created_at->copy()->timezone('Asia/Dhaka')->locale(app()->getLocale())->translatedFormat('d F Y, H:i:s') }}
                            </span>
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>

        <aside class="space-y-6">
            <div class="rounded-3xl border border-slate-200 bg-white p-7 shadow-sm">
                <h2 class="text-lg font-extrabold text-[#102f3a]">{{ __('evidence.show.details_heading') }}</h2>

                <dl class="mt-5 space-y-4 text-sm">
                    <div>
                        <dt class="text-xs text-slate-500">{{ __('evidence.show.type') }}</dt>
                        <dd class="mt-0.5 font-semibold">{{ $item->mime_type }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ __('evidence.show.size') }}</dt>
                        <dd class="mt-0.5 font-semibold">{{ $item->humanSize() }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ __('evidence.show.uploaded_at') }}</dt>
                        <dd class="mt-0.5 font-semibold">
                            {{ $item->created_at->copy()->timezone('Asia/Dhaka')->locale(app()->getLocale())->translatedFormat('d F Y, H:i') }}
                        </dd>
                    </div>
                    @if ($item->description)
                        <div>
                            <dt class="text-xs text-slate-500">{{ __('evidence.form.description') }}</dt>
                            <dd class="mt-0.5 break-words font-semibold">{{ $item->description }}</dd>
                        </div>
                    @endif
                    <div>
                        <dt class="text-xs text-slate-500">SHA-256</dt>
                        <dd class="mt-0.5 break-all font-mono text-xs">{{ $item->sha256 }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ __('evidence.show.encryption') }}</dt>
                        <dd class="mt-0.5 font-semibold">XChaCha20-Poly1305 · v{{ $item->encryption_version }}</dd>
                    </div>
                </dl>
            </div>

            <div class="space-y-3 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                <a
                    href="{{ route('evidence.download', $item) }}"
                    class="block w-full rounded-xl bg-[#07655d] px-5 py-3 text-center text-sm font-bold text-white hover:bg-[#054f49]"
                >
                    {{ __('evidence.actions.download_original') }}
                </a>
                <p class="text-xs leading-5 text-slate-500">{{ __('evidence.show.download_note') }}</p>

                @if ($canDelete)
                    <form
                        method="POST"
                        action="{{ route('evidence.destroy', $item) }}"
                        onsubmit="return confirm(@js(__('evidence.actions.delete_confirm')))"
                    >
                        @csrf
                        @method('DELETE')
                        <button
                            type="submit"
                            class="w-full rounded-xl border border-rose-200 bg-rose-50 px-5 py-2.5 text-xs font-bold text-rose-700 hover:bg-rose-100"
                        >
                            {{ __('evidence.actions.delete') }}
                        </button>
                    </form>
                @endif
            </div>
        </aside>
    </div>
</section>

@endsection
