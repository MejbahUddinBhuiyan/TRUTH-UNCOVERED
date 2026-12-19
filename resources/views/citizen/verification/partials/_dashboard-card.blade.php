{{-- Citizen dashboard card: Verified Citizen badge status (Member-3). --}}
@php
    $verificationUser = auth()->user();
    $latestVerification = $verificationUser->latestCitizenVerificationRequest;
@endphp
<div class="mt-6 rounded-2xl border border-slate-200 bg-white p-7 shadow-sm">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <h2 class="text-xl font-bold">{{ __('verification.dashboard.heading') }}</h2>
            <p class="mt-2 text-sm leading-6 text-slate-600">
                @if ($verificationUser->isVerifiedCitizen())
                    {{ __('verification.dashboard.verified_text') }}
                @elseif ($latestVerification?->isActive())
                    {{ __('verification.dashboard.active_text', ['status' => $latestVerification->status->label()]) }}
                @else
                    {{ __('verification.dashboard.unverified_text') }}
                @endif
            </p>
            <p class="mt-2 text-xs text-slate-500">{{ __('verification.dashboard.anonymous_note') }}</p>
        </div>
        <div class="flex flex-col items-end gap-3">
            @if ($verificationUser->isVerifiedCitizen())
                <x-verified-citizen-badge :user="$verificationUser" size="lg" />
            @elseif ($latestVerification)
                <span class="rounded-full border px-3 py-1 text-xs font-bold {{ $latestVerification->status->badgeClasses() }}">{{ $latestVerification->status->label() }}</span>
            @else
                <span class="rounded-full border border-slate-200 bg-slate-50 px-3 py-1 text-xs font-bold text-slate-700">{{ __('verification.statuses.not_verified') }}</span>
            @endif
            <a href="{{ route('citizen.verification.index') }}" class="rounded-xl bg-[#07655d] px-5 py-2.5 text-sm font-bold text-white hover:bg-[#054f49]">
                {{ __('verification.dashboard.open') }}
            </a>
        </div>
    </div>
</div>
