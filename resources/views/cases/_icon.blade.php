<svg class="{{ $class ?? 'h-5 w-5' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    @switch($icon ?? 'case')
        @case('back')
            <path d="m12 19-7-7 7-7M5 12h14"/>
            @break
        @case('check')
            <path d="m5 12 4 4L19 6"/>
            @break
        @case('follow_up')
            <path d="M12 5v14M5 12h14"/>
            @break
        @case('case_stage_changed')
            <path d="m9 12 2 2 4-4M12 3l8 4v5c0 5-4 8-8 10-4-2-8-5-8-10V7z"/>
            @break
        @case('evidence')
            <rect x="4" y="10" width="16" height="11" rx="2"/>
            <path d="M8 10V7a4 4 0 0 1 8 0v3"/>
            @break
        @default
            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h5"/>
    @endswitch
</svg>
