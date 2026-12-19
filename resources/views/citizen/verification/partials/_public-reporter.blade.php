{{-- Public reporter label (Member-3). Server decides; no identity is ever sent to the browser. --}}
@php
    $reporterLabelKey = app(\App\Services\CitizenVerification\PublicReporterLabel::class)->forReference($reference ?? null);
@endphp
<div>
    <dt class="text-sm text-slate-500">{{ __('verification.public.reporter') }}</dt>
    <dd class="mt-1 flex items-center gap-2 font-semibold">
        @if ($reporterLabelKey === \App\Services\CitizenVerification\PublicReporterLabel::VERIFIED)
            <x-verified-citizen-badge :show="true" />
            <span class="sr-only">{{ __('verification.public.identity_withheld') }}</span>
        @else
            <svg viewBox="0 0 24 24" class="h-4 w-4 text-[#07655d]" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 3l7 3v5c0 4.5-3 8.2-7 10-4-1.8-7-5.5-7-10V6l7-3z"/></svg>
            {{ __($reporterLabelKey) }}
        @endif
    </dd>
</div>
