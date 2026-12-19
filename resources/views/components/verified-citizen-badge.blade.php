{{--
    Verified Citizen badge (Member-3).
    Renders ONLY when the given user currently holds a valid verification.
    Usage: <x-verified-citizen-badge :user="$user" />  or  <x-verified-citizen-badge :show="true" />
    Teal check icon in the project style; not an official government mark.
--}}
@props(['user' => null, 'show' => null, 'size' => 'sm'])

@php
    $visible = $show ?? ($user?->isVerifiedCitizen() ?? false);
    $text = $size === 'lg' ? 'text-sm px-3.5 py-1.5' : 'text-xs px-3 py-1';
@endphp

@if ($visible)
    <span
        {{ $attributes->merge(['class' => "inline-flex items-center gap-1.5 rounded-full border border-[#bfe2d6] bg-[#eff7f2] font-bold text-[#07655d] {$text}"]) }}
        title="{{ __('verification.badge.meaning') }}"
    >
        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M12 3l7 3v5c0 4.5-3 8.2-7 10-4-1.8-7-5.5-7-10V6l7-3z"/>
            <path d="M9 12l2 2 4-4"/>
        </svg>
        <span>{{ __('verification.badge.label') }}</span>
    </span>
@endif
