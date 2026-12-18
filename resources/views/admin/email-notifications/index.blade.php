@extends('layouts.admin')

@section('title', __('multi_admin.emails.title').' — Truth Uncovered')

@section('content')
@php
    $input = 'w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm';
    $badge = static fn (string $status): string => match ($status) {
        'accepted' => 'border-emerald-200 bg-emerald-50 text-emerald-900',
        'failed' => 'border-red-200 bg-red-50 text-red-900',
        'queued', 'pending' => 'border-amber-200 bg-amber-50 text-amber-900',
        'delivery_unknown' => 'border-indigo-200 bg-indigo-50 text-indigo-900',
        default => 'border-slate-200 bg-slate-100 text-slate-700',
    };
@endphp
<div class="space-y-6">
    <header>
        <h1 class="text-3xl font-extrabold">{{ __('multi_admin.emails.title') }}</h1>
        <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">{{ __('multi_admin.emails.subtitle') }}</p>
    </header>

    <p class="rounded-xl border px-5 py-4 text-sm font-semibold {{ $brevoEnabled && $brevoConfigured ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-amber-200 bg-amber-50 text-amber-950' }}" data-brevo-state>
        {{ $brevoEnabled && $brevoConfigured ? __('multi_admin.emails.enabled') : ($brevoEnabled ? __('multi_admin.emails.not_configured') : __('multi_admin.emails.disabled')) }}
    </p>

    <div class="grid gap-3 sm:grid-cols-3 xl:grid-cols-6">
        @foreach (\App\Models\EmailNotification::STATUSES as $status)
            <a href="{{ route('admin.email-notifications.index', ['status' => $status]) }}" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm hover:border-[#07655d]">
                <p class="text-xs font-semibold text-slate-600">{{ __('multi_admin.emails.statuses.'.$status) }}</p>
                <p class="mt-1 text-2xl font-extrabold">{{ (int) ($counts[$status] ?? 0) }}</p>
            </a>
        @endforeach
    </div>

    <form method="GET" class="grid gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:grid-cols-3">
        <div>
            <label for="email-status" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.emails.status') }}</label>
            <select id="email-status" name="status" class="{{ $input }}"><option value="">{{ __('multi_admin.common.all') }}</option>
                @foreach (\App\Models\EmailNotification::STATUSES as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ __('multi_admin.emails.statuses.'.$status) }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="email-event" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.emails.event') }}</label>
            <select id="email-event" name="event" class="{{ $input }}"><option value="">{{ __('multi_admin.common.all') }}</option>
                @foreach (\App\Models\EmailNotification::EVENTS as $event)<option value="{{ $event }}" @selected(($filters['event'] ?? '') === $event)>{{ __('multi_admin.emails.events.'.str_replace('report.', '', $event)) }}</option>@endforeach
            </select>
        </div>
        <div class="flex items-end gap-3">
            <button type="submit" class="inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white">{{ __('multi_admin.common.apply') }}</button>
            <a href="{{ route('admin.email-notifications.index') }}" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-5 py-3 text-sm font-bold">{{ __('multi_admin.common.clear') }}</a>
        </div>
    </form>

    <section class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full text-left text-sm">
            <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th scope="col" class="px-4 py-3">{{ __('multi_admin.emails.created') }}</th>
                    <th scope="col" class="px-4 py-3">{{ __('multi_admin.emails.event') }}</th>
                    <th scope="col" class="px-4 py-3">{{ __('multi_admin.emails.recipient') }}</th>
                    <th scope="col" class="px-4 py-3">{{ __('multi_admin.emails.report') }}</th>
                    <th scope="col" class="px-4 py-3">{{ __('multi_admin.emails.status') }}</th>
                    <th scope="col" class="px-4 py-3">{{ __('multi_admin.emails.details') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($notifications as $notification)
                    <tr class="align-top" data-email-row="{{ $notification->status }}">
                        <td class="whitespace-nowrap px-4 py-3">{{ $notification->created_at?->copy()->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}</td>
                        <td class="px-4 py-3">{{ __('multi_admin.emails.events.'.str_replace('report.', '', $notification->event)) }}@if ($notification->is_demo) <span class="ml-1 rounded bg-slate-100 px-2 py-0.5 text-xs">{{ __('multi_admin.emails.demo') }}</span>@endif</td>
                        <td class="px-4 py-3">{{ \App\Http\Controllers\Admin\EmailNotificationController::maskEmail($notification->user?->email) }} &middot; {{ strtoupper($notification->locale) }}</td>
                        <td class="px-4 py-3">@if ($notification->report)<a href="{{ route('admin.reports.show', $notification->report) }}" class="font-semibold text-[#07655d] underline">{{ $notification->report->reference }}</a>@else — @endif</td>
                        <td class="px-4 py-3"><span class="rounded-full border px-3 py-1 text-xs font-bold {{ $badge($notification->status) }}">{{ __('multi_admin.emails.statuses.'.$notification->status) }}</span></td>
                        <td class="px-4 py-3 text-xs text-slate-600">
                            {{ __('multi_admin.emails.attempts', ['count' => $notification->attempts]) }}
                            @if ($notification->last_http_status) &middot; HTTP {{ $notification->last_http_status }}@endif
                            @if ($notification->last_error_code) &middot; {{ $notification->last_error_code }}@endif
                            @if ($notification->skip_reason) &middot; {{ __('multi_admin.emails.skip_reasons.'.$notification->skip_reason) }}@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-slate-600">{{ __('multi_admin.emails.empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
    {{ $notifications->links() }}
    <p class="text-xs leading-5 text-slate-500">{{ __('multi_admin.emails.accepted_note') }}</p>
</div>
@endsection
