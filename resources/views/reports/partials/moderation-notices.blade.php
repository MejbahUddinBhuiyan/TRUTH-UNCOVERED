@php
    $user = auth()->user();
    $offenderService = app(\App\Services\Moderation\RepeatOffenderService::class);
    $reportingRestriction = $user ? $offenderService->activeReportingRestriction($user) : null;
    $flaggingRestriction = $user ? $offenderService->activeFlaggingRestriction($user) : null;
    $recentWarningsCount = $user
        ? $user->moderationActions()
            ->where('action_type', \App\Enums\UserModerationActionType::Warning->value)
            ->where('created_at', '>=', now()->subDays((int) config('moderation.repeat_offender_window_days', 90)))
            ->count()
        : 0;
    $moderationNotifications = $user
        ? $user->notifications()
            ->where('data->type', 'like', 'moderation.%')
            ->latest()
            ->limit(3)
            ->get()
        : collect();
@endphp

@if ($reportingRestriction || $flaggingRestriction || $recentWarningsCount > 0 || $moderationNotifications->isNotEmpty())
    <section
        aria-label="{{ __('moderation.citizen.restriction_banner_title') }}"
        class="mb-8 space-y-3 rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-950"
    >
        <h2 class="font-bold text-amber-950">
            {{ __('moderation.citizen.restriction_banner_title') }}
        </h2>

        @if ($reportingRestriction)
            <p class="rounded-xl border border-rose-200 bg-rose-50 p-3 font-semibold text-rose-900" role="alert">
                {{ __('moderation.citizen.reporting_restricted_banner', [
                    'until' => $reportingRestriction->expires_at?->locale(app()->getLocale())->translatedFormat('d F Y, H:i') ?? '—',
                ]) }}
            </p>
        @endif

        @if ($flaggingRestriction)
            <p class="rounded-xl border border-orange-200 bg-orange-50 p-3 font-semibold text-orange-900">
                {{ __('moderation.citizen.flagging_restricted_banner', [
                    'until' => $flaggingRestriction->expires_at?->locale(app()->getLocale())->translatedFormat('d F Y, H:i') ?? '—',
                ]) }}
            </p>
        @endif

        @if ($recentWarningsCount > 0)
            <p>{{ __('moderation.citizen.warning_notice_banner') }}</p>
        @endif

        @if ($moderationNotifications->isNotEmpty())
            <div class="pt-1">
                <p class="text-xs font-bold uppercase tracking-wider text-amber-900">
                    {{ __('moderation.citizen.recent_notifications_title') }}
                </p>
                <ul class="mt-2 space-y-1.5 text-xs text-amber-900">
                    @foreach ($moderationNotifications as $notification)
                        @php
                            $payload = $notification->data ?? [];
                            $key = $payload['message_key'] ?? null;
                            $actionLabel = isset($payload['action']) && \Illuminate\Support\Facades\Lang::has('moderation.user_actions.'.$payload['action'])
                                ? __('moderation.user_actions.'.$payload['action'])
                                : ($payload['outcome'] ?? $payload['action'] ?? '');
                        @endphp
                        <li>
                            @if ($key && \Illuminate\Support\Facades\Lang::has($key))
                                {{ __($key, [
                                    'reference' => $payload['report_reference'] ?? '',
                                    'outcome' => $payload['outcome'] ?? '',
                                    'action' => $actionLabel,
                                    'expires' => $payload['expires_at'] ?? '—',
                                    'reason' => $payload['reason'] ?? '',
                                ]) }}
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </section>
@endif
