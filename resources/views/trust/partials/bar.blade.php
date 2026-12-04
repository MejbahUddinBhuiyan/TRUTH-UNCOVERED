{{-- Simple accessible horizontal bar. Expects $label, $value (0–100 scale or count), $max, $text, $colour --}}
@php
    $width = ($max ?? 0) > 0 ? max(0, min(100, ($value / $max) * 100)) : 0;
@endphp
<div class="grid grid-cols-[8rem_1fr_auto] items-center gap-3 text-sm sm:grid-cols-[10rem_1fr_auto]">
    <span class="truncate font-semibold text-slate-700">{{ $label }}</span>
    <span class="h-3 overflow-hidden rounded-full bg-slate-100"
          role="img" aria-label="{{ $label }}: {{ $text }}">
        <span class="block h-full rounded-full {{ $colour ?? 'bg-[#07655d]' }}" style="width: {{ $width }}%"></span>
    </span>
    <span class="min-w-[4rem] text-right font-bold text-slate-700">{{ $text }}</span>
</div>
