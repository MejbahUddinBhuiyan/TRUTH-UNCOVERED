@props([
    'icon' => 'star',
    'color' => 'teal',
    'unlocked' => true,
    'size' => 'md',
])

@php
    $palette = match ($color) {
        'emerald' => $unlocked ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-100 text-slate-400 border-slate-200',
        'blue' => $unlocked ? 'bg-sky-50 text-sky-700 border-sky-200' : 'bg-slate-100 text-slate-400 border-slate-200',
        'purple' => $unlocked ? 'bg-violet-50 text-violet-700 border-violet-200' : 'bg-slate-100 text-slate-400 border-slate-200',
        'amber' => $unlocked ? 'bg-amber-50 text-amber-700 border-amber-200' : 'bg-slate-100 text-slate-400 border-slate-200',
        'gold' => $unlocked ? 'bg-yellow-50 text-yellow-700 border-yellow-300' : 'bg-slate-100 text-slate-400 border-slate-200',
        default => $unlocked ? 'bg-[#e6f4ef] text-[#07655d] border-[#b7ddd0]' : 'bg-slate-100 text-slate-400 border-slate-200',
    };

    $boxSize = match ($size) {
        'sm' => 'h-8 w-8 rounded-lg',
        'lg' => 'h-14 w-14 rounded-2xl',
        default => 'h-11 w-11 rounded-xl',
    };

    $svgSize = match ($size) {
        'sm' => 'h-4 w-4',
        'lg' => 'h-7 w-7',
        default => 'h-5 w-5',
    };
@endphp

<span {{ $attributes->merge(['class' => "inline-flex shrink-0 items-center justify-center border {$palette} {$boxSize}"]) }} aria-hidden="true">
    @switch($icon)
        @case('helping_hand')
            <svg class="{{ $svgSize }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 21c-3.5-2.6-6-5-7.4-7.5A4.6 4.6 0 0 1 12 7.8a4.6 4.6 0 0 1 7.4 5.7C18 16 15.5 18.4 12 21Z"/>
                <path d="m9.5 12.5 1.8 1.8 3.2-3.4"/>
            </svg>
            @break

        @case('open_book')
            <svg class="{{ $svgSize }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                <path d="M2 5.5A2.5 2.5 0 0 1 4.5 3H11v17H4.5A2.5 2.5 0 0 0 2 22V5.5Z"/>
                <path d="M22 5.5A2.5 2.5 0 0 0 19.5 3H13v17h6.5A2.5 2.5 0 0 1 22 22V5.5Z"/>
            </svg>
            @break

        @case('shield_heart')
            <svg class="{{ $svgSize }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 22s8-3.8 8-10V5.5L12 2.5 4 5.5V12c0 6.2 8 10 8 10Z"/>
                <path d="M12 15.5c-2.2-1.6-3.5-3-3.5-4.6a2 2 0 0 1 3.5-1.3 2 2 0 0 1 3.5 1.3c0 1.6-1.3 3-3.5 4.6Z"/>
            </svg>
            @break

        @case('medal')
            <svg class="{{ $svgSize }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                <path d="M7.2 2h9.6l-2.4 7h-4.8L7.2 2Z"/>
                <circle cx="12" cy="15.5" r="5.5"/>
                <path d="m12 12.8.8 1.6 1.8.3-1.3 1.2.3 1.8-1.6-.9-1.6.9.3-1.8-1.3-1.2 1.8-.3.8-1.6Z"/>
            </svg>
            @break

        @case('trophy')
            <svg class="{{ $svgSize }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                <path d="M6 4h12v4a6 6 0 0 1-12 0V4Z"/>
                <path d="M6 5H4a1 1 0 0 0-1 1v1.5A3.5 3.5 0 0 0 6.5 11"/>
                <path d="M18 5h2a1 1 0 0 1 1 1v1.5A3.5 3.5 0 0 1 17.5 11"/>
                <path d="M12 14v5"/>
                <path d="M8 21h8"/>
            </svg>
            @break

        @default
            <svg class="{{ $svgSize }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                <path d="m12 3 2.6 5.3 5.9.9-4.3 4.2 1 5.9L12 16.5l-5.2 2.8 1-5.9-4.3-4.2 5.9-.9L12 3Z"/>
            </svg>
    @endswitch
</span>
