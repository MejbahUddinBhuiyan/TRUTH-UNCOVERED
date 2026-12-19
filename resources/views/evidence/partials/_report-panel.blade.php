{{-- Encrypted Evidence Vault panel shown on the report details page (Member-2). --}}
@php
    $evidenceCount = \App\Models\EvidenceItem::query()->forReport($report)->count();
@endphp

<div class="rounded-3xl border border-[#bfe2d6] bg-[#eff7f2] p-6 shadow-sm">
    <div class="flex items-center gap-3">
        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#07655d] text-white" aria-hidden="true">
            <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <rect x="4" y="10" width="16" height="11" rx="2"/>
                <path d="M8 10V7a4 4 0 0 1 8 0v3"/>
            </svg>
        </div>
        <h2 class="text-lg font-extrabold text-[#102f3a]">{{ __('evidence.panel.heading') }}</h2>
    </div>

    <p class="mt-3 text-sm leading-6 text-slate-600">
        {{ trans_choice('evidence.panel.count', $evidenceCount, ['count' => $evidenceCount]) }}
    </p>

    <a
        href="{{ route('evidence.index', $report) }}"
        class="mt-4 block w-full rounded-xl bg-[#07655d] px-5 py-3 text-center text-sm font-bold text-white hover:bg-[#054f49]"
    >
        {{ __('evidence.panel.open') }}
    </a>
</div>
