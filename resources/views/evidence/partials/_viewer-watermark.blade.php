{{--
    On-screen watermark over every preview. It names the signed-in viewer and
    the time, so a screenshot shows who looked at it. It is a deterrent, not
    DRM: the server-side watermarked copy (images) is the real protection.
--}}
<div class="pointer-events-none absolute inset-0 select-none overflow-hidden" aria-hidden="true">
    <div class="absolute -inset-1/2 flex rotate-[-30deg] flex-wrap content-start gap-x-16 gap-y-14 p-8">
        @for ($i = 0; $i < 60; $i++)
            <span class="whitespace-nowrap text-sm font-bold tracking-wide text-white/40 [text-shadow:0_1px_2px_rgba(0,0,0,0.55)]">
                TRUTH UNCOVERED · {{ $viewer->email }} · {{ now()->format('Y-m-d H:i') }}
            </span>
        @endfor
    </div>
</div>
