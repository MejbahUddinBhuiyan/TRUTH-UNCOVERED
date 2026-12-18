@php
    $fallbackUrl = $fallback ?? route('home');
@endphp

<a
    href="{{ $fallbackUrl }}"
    onclick="if (window.history.length > 1) { event.preventDefault(); window.history.back(); }"
    title="{{ __('ui.back_previous_aria') }}"
    aria-label="{{ __('ui.back_previous_aria') }}"
    data-corner-back-button
    class="inline-flex h-10 shrink-0 items-center gap-1.5 rounded-xl border border-slate-200 bg-[#f8fbf9] px-3 text-xs font-bold text-[#102f3a] shadow-sm transition hover:border-[#07655d] hover:bg-[#e6f4ef] hover:text-[#07655d]"
>
    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
    </svg>
    <span class="hidden sm:inline">{{ __('ui.back_previous') }}</span>
</a>
