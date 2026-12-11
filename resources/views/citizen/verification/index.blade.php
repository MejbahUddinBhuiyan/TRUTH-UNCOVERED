@extends('layouts.site')

@section('title', __('verification.citizen.page_title'))

@section('content')
@use('App\Enums\CitizenVerificationStatus', 'S')
@php
    $status = $current?->status;
@endphp

<section class="bg-gradient-to-br from-[#f1f8f4] to-[#e3f0e9] py-14">
    <div class="mx-auto max-w-5xl px-5">
        <a href="{{ route('dashboard') }}" class="text-sm font-bold text-[#07655d] hover:underline">&larr; {{ __('verification.citizen.back_dashboard') }}</a>
        <p class="mt-6 text-xs font-extrabold uppercase tracking-[0.2em] text-[#b57b3b]">{{ __('verification.citizen.eyebrow') }}</p>
        <h1 class="mt-3 text-3xl font-extrabold leading-tight text-[#102f3a] sm:text-5xl">{{ __('verification.citizen.heading') }}</h1>
        <p class="mt-4 max-w-3xl text-base leading-7 text-[#526873]">{{ __('verification.citizen.intro') }}</p>
    </div>
</section>

<section class="mx-auto max-w-5xl space-y-6 px-5 py-10">
    @if (session('status'))
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-900" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-semibold text-rose-900" role="alert">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    <div class="grid items-start gap-6 lg:grid-cols-3">
        <article class="rounded-3xl border border-[#dce7e4] bg-white p-7 shadow-sm lg:col-span-2">
            <div class="flex flex-wrap items-center gap-4">
                <div class="flex h-14 w-14 items-center justify-center rounded-full bg-[#eff7f2] text-[#07655d]" aria-hidden="true">
                    <svg viewBox="0 0 24 24" class="h-7 w-7" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/></svg>
                </div>
                <div class="min-w-0">
                    <p class="break-words text-lg font-extrabold text-[#102f3a]">{{ $user->name }}</p>
                    @if ($user->isVerifiedCitizen())
                        <x-verified-citizen-badge :user="$user" class="mt-1" />
                    @else
                        <p class="text-sm text-[#526873]">{{ __('verification.statuses.not_verified') }}</p>
                    @endif
                </div>
            </div>

            <div class="mt-6 border-t border-[#dce7e4] pt-6">
                <h2 class="text-xl font-extrabold text-[#102f3a]">{{ __('verification.citizen.identity_heading') }}</h2>

                @if ($user->isAdmin())
                    <p class="mt-3 text-sm leading-6 text-[#526873]">{{ __('verification.errors.admins_cannot_request') }}</p>
                @elseif ($current === null)
                    <p class="mt-3 text-sm leading-6 text-[#526873]">{{ __('verification.citizen.state.none') }}</p>
                @else
                    <div class="mt-4 flex flex-wrap items-center gap-3">
                        <span class="rounded-full border px-3 py-1 text-xs font-bold {{ $status->badgeClasses() }}">{{ $status->label() }}</span>
                        <span class="font-mono text-xs text-[#526873]">{{ $current->public_reference }}</span>
                    </div>
                    <p class="mt-4 text-sm leading-6 text-[#526873]">{{ __('verification.citizen.state.'.$status->value) }}</p>

                    <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2">
                        <div><dt class="text-xs text-[#526873]">{{ __('verification.citizen.submitted_on') }}</dt><dd class="mt-1 font-semibold">{{ $current->submitted_at->locale(app()->getLocale())->translatedFormat('d F Y') }}</dd></div>
                        @if ($status === S::Approved && $user->citizen_verified_at)
                            <div><dt class="text-xs text-[#526873]">{{ __('verification.citizen.approved_on') }}</dt><dd class="mt-1 font-semibold">{{ $user->citizen_verified_at->locale(app()->getLocale())->translatedFormat('d F Y') }}</dd></div>
                        @endif
                        @if ($status === S::Rejected)
                            <div class="sm:col-span-2"><dt class="text-xs text-[#526873]">{{ __('verification.citizen.feedback') }}</dt>
                                <dd class="mt-1 font-semibold">{{ __('verification.rejection_reasons.'.$current->rejection_reason) }}</dd>
                                @if ($current->citizen_feedback)<dd class="mt-1 whitespace-pre-line break-words text-[#526873]">{{ $current->citizen_feedback }}</dd>@endif
                            </div>
                        @endif
                        @if ($status === S::Revoked)
                            <div><dt class="text-xs text-[#526873]">{{ __('verification.citizen.revoked_on') }}</dt><dd class="mt-1 font-semibold">{{ $current->revoked_at?->locale(app()->getLocale())->translatedFormat('d F Y') }}</dd></div>
                        @endif
                    </dl>
                @endif

                <div class="mt-6 flex flex-wrap gap-3">
                    @if ($canRequest)
                        <a href="{{ route('citizen.verification.create') }}" class="rounded-xl bg-[#07655d] px-6 py-3 text-sm font-bold text-white hover:bg-[#054f49]">
                            {{ $current ? __('verification.citizen.request_again') : __('verification.citizen.request') }}
                        </a>
                    @endif
                    @if ($current && $status === S::Pending)
                        <form method="POST" action="{{ route('citizen.verification.cancel', $current) }}" onsubmit="return confirm(@js(__('verification.citizen.cancel_confirm')))">
                            @csrf
                            <button type="submit" class="rounded-xl border border-rose-200 bg-rose-50 px-6 py-3 text-sm font-bold text-rose-700 hover:bg-rose-100">{{ __('verification.citizen.cancel') }}</button>
                        </form>
                    @endif
                </div>
            </div>

            <div class="mt-6 flex items-center justify-between gap-3 rounded-2xl bg-[#f5f9f6] p-4 text-sm">
                <span class="flex items-center gap-2 font-semibold text-[#102f3a]">
                    <svg viewBox="0 0 24 24" class="h-4 w-4 text-[#07655d]" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 3l7 3v5c0 4.5-3 8.2-7 10-4-1.8-7-5.5-7-10V6l7-3z"/></svg>
                    {{ __('verification.citizen.anonymous_reporting') }}
                </span>
                <span class="font-bold text-[#07655d]">{{ __('verification.citizen.enabled') }}</span>
            </div>
            <p class="mt-2 text-xs text-[#526873]">{{ __('verification.citizen.anonymous_reporting_help') }}</p>
        </article>

        <aside class="space-y-6">
            <div class="rounded-3xl border border-[#dce7e4] bg-white p-6 shadow-sm">
                <h2 class="text-lg font-extrabold text-[#102f3a]">{{ __('verification.badge.what_heading') }}</h2>
                <p class="mt-3 text-sm leading-6 text-[#526873]">{{ __('verification.badge.meaning') }}</p>
                <h3 class="mt-4 text-sm font-bold text-[#102f3a]">{{ __('verification.badge.not_heading') }}</h3>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-[#526873]">
                    @foreach (__('verification.badge.not_points') as $point)<li>{{ $point }}</li>@endforeach
                </ul>
            </div>

            @if ($current)
                <div class="rounded-3xl border border-[#dce7e4] bg-white p-6 shadow-sm">
                    <h2 class="text-lg font-extrabold text-[#102f3a]">{{ __('verification.citizen.history') }}</h2>
                    <ol class="mt-3 space-y-2 text-sm">
                        @foreach ($current->events as $event)
                            <li class="rounded-xl bg-[#f5f9f6] px-3 py-2"><span class="font-semibold">{{ $event->label() }}</span><br><span class="text-xs text-[#526873]">{{ $event->created_at->locale(app()->getLocale())->translatedFormat('d F Y, H:i') }}</span></li>
                        @endforeach
                    </ol>
                    @if ($history->isNotEmpty())
                        <h3 class="mt-4 text-sm font-bold text-[#102f3a]">{{ __('verification.citizen.previous_requests') }}</h3>
                        <ul class="mt-2 space-y-1 text-xs text-[#526873]">
                            @foreach ($history as $old)<li>{{ $old->public_reference }} · {{ $old->status->label() }} · {{ $old->submitted_at->format('Y-m-d') }}</li>@endforeach
                        </ul>
                    @endif
                </div>
            @endif
        </aside>
    </div>
</section>
@endsection
