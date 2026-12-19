@extends('layouts.site')

@section('title', __('civic_rewards.profile.page_title'))

@section('content')
@php
    $locale = app()->getLocale();
    $allBadges = array_merge($summary['earned'], $summary['locked']);
    usort($allBadges, fn (array $a, array $b): int => $a['badge']->sort_order <=> $b['badge']->sort_order);
    $earnedCount = count($summary['earned']);
    $totalBadges = count($allBadges);
    $nextBadge = $summary['next_achievement'];
@endphp

<section class="mx-auto max-w-7xl px-5 py-12" aria-labelledby="contributions-heading">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="max-w-3xl">
            <p class="text-sm font-bold uppercase tracking-wider text-[#07655d]">{{ __('civic_rewards.profile.eyebrow') }}</p>
            <h1 id="contributions-heading" class="mt-2 text-3xl font-extrabold text-[#102f3a] sm:text-4xl">{{ __('civic_rewards.profile.title') }}</h1>
            <p class="mt-3 leading-7 text-slate-600">{{ __('civic_rewards.profile.subtitle') }}</p>
        </div>
        <div class="flex flex-wrap gap-3">
            <a href="{{ route('leaderboard.index') }}" class="inline-flex min-h-11 items-center rounded-xl border border-[#07655d] bg-white px-4 py-2.5 text-sm font-bold text-[#07655d] transition hover:bg-[#e6f4ef]">
                {{ __('civic_rewards.profile.view_leaderboard') }}
            </a>
            <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold text-[#102f3a] transition hover:bg-slate-100">
                {{ __('civic_rewards.profile.back_dashboard') }}
            </a>
        </div>
    </div>

    @if (session('status'))
        <div role="status" class="mt-6 rounded-2xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-semibold text-emerald-950">
            {{ session('status') }}
        </div>
    @endif

    @if (session('error') || $errors->any())
        <div role="alert" class="mt-6 rounded-2xl border border-rose-200 bg-rose-50 px-5 py-4 text-sm font-semibold text-rose-950">
            {{ session('error') ?: $errors->first() }}
        </div>
    @endif

    <!-- Summary Cards -->
    <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-2xl border border-[#dcece0] bg-white p-6 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wide text-slate-500">{{ __('civic_rewards.profile.cards.total_points') }}</p>
            <p class="mt-2 text-3xl font-extrabold text-[#07655d]" data-civic-points-total>{{ $summary['metrics']['civic_points'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wide text-slate-500">{{ __('civic_rewards.profile.cards.earned_badges') }}</p>
            <p class="mt-2 text-3xl font-extrabold text-[#102f3a]">{{ $earnedCount }} / {{ $totalBadges }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wide text-slate-500">{{ __('civic_rewards.profile.cards.approved_follow_ups') }}</p>
            <p class="mt-2 text-3xl font-extrabold text-[#102f3a]">{{ $summary['metrics']['approved_follow_ups'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wide text-slate-500">{{ __('civic_rewards.profile.cards.approved_articles') }}</p>
            <p class="mt-2 text-3xl font-extrabold text-[#102f3a]">{{ $summary['metrics']['approved_articles'] }}</p>
        </div>
    </div>

    <!-- Progress to Next Achievement -->
    <section class="mt-8 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="next-achievement-heading">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="next-achievement-heading" class="text-lg font-extrabold text-[#102f3a]">{{ __('civic_rewards.profile.progress.heading') }}</h2>
            @if ($nextBadge)
                <span class="text-sm font-bold text-[#07655d]">
                    {{ __('civic_rewards.profile.progress.next_label', [
                        'badge' => $nextBadge['badge']->localizedName($locale),
                        'current' => $nextBadge['current'],
                        'threshold' => $nextBadge['threshold'],
                    ]) }}
                </span>
            @endif
        </div>

        @if ($nextBadge)
            <div class="mt-4 h-3 w-full overflow-hidden rounded-full bg-slate-100" role="progressbar" aria-valuenow="{{ $nextBadge['percent'] }}" aria-valuemin="0" aria-valuemax="100">
                <div class="h-full rounded-full bg-[#07655d] transition-all" style="width: {{ $nextBadge['percent'] }}%"></div>
            </div>
            <p class="mt-2 text-xs font-semibold text-slate-600">
                {{ __('civic_rewards.profile.progress.remaining', [
                    'remaining' => max(0, $nextBadge['threshold'] - $nextBadge['current']),
                    'badge' => $nextBadge['badge']->localizedName($locale),
                ]) }}
            </p>
        @else
            <p class="mt-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-900">
                {{ __('civic_rewards.profile.progress.all_unlocked') }}
            </p>
        @endif
    </section>

    <!-- Achievement Badges Grid & Leaderboard Privacy -->
    <div class="mt-8 grid gap-6 lg:grid-cols-3">
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm lg:col-span-2" aria-labelledby="badges-grid-heading">
            <h2 id="badges-grid-heading" class="text-xl font-extrabold text-[#102f3a]">{{ __('civic_rewards.profile.badges.heading') }}</h2>
            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                @foreach ($allBadges as $entry)
                    @php $badge = $entry['badge']; @endphp
                    <article class="rounded-2xl border p-4 {{ $entry['earned'] ? 'border-[#b7ddd0] bg-[#f7fbf8]' : 'border-slate-200 bg-slate-50/70' }}">
                        <div class="flex items-start gap-3">
                            <x-civic-badge-icon :icon="$badge->icon_key" :color="$badge->color_token" :unlocked="$entry['earned']" />
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <h3 class="text-base font-extrabold text-[#102f3a]">{{ $badge->localizedName($locale) }}</h3>
                                    @if ($entry['earned'])
                                        <span class="rounded-full bg-[#e6f4ef] px-2.5 py-0.5 text-xs font-bold text-[#07655d]">{{ __('civic_rewards.profile.badges.earned_tag') }}</span>
                                    @else
                                        <span class="rounded-full bg-slate-200 px-2.5 py-0.5 text-xs font-bold text-slate-700">{{ __('civic_rewards.profile.badges.locked_tag') }}</span>
                                    @endif
                                </div>
                                <p class="mt-1 text-sm leading-6 text-slate-600">{{ $badge->localizedDescription($locale) }}</p>
                                <p class="mt-2 text-xs font-semibold text-slate-500">
                                    {{ $badge->localizedRequirement($locale) }}
                                    @if ($entry['earned'] && $entry['earned_at'])
                                        &middot; {{ __('civic_rewards.profile.badges.earned_on', ['date' => $entry['earned_at']->format('Y-m-d')]) }}
                                    @else
                                        &middot; {{ __('civic_rewards.profile.badges.progress_label', ['current' => $entry['current'], 'threshold' => $entry['threshold']]) }}
                                    @endif
                                </p>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>

        <!-- Opt-In / Opt-Out Leaderboard Privacy Controls -->
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="leaderboard-privacy-heading">
            <h2 id="leaderboard-privacy-heading" class="text-xl font-extrabold text-[#102f3a]">{{ __('civic_rewards.profile.privacy.heading') }}</h2>
            <p class="mt-3 text-sm leading-6 text-slate-600">{{ __('civic_rewards.profile.privacy.intro') }}</p>

            <div class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm">
                <p class="font-bold text-slate-700">{{ __('civic_rewards.profile.privacy.current_status') }}</p>
                <p class="mt-1 font-semibold {{ $preference['is_public'] ? 'text-[#07655d]' : 'text-slate-700' }}" data-leaderboard-visibility-state>
                    @if ($preference['is_public'] && $preference['rank'])
                        {{ __('civic_rewards.profile.privacy.public_status', ['rank' => $preference['rank']]) }}
                    @elseif ($preference['is_public'])
                        {{ __('civic_rewards.profile.privacy.public_status_unranked') }}
                    @else
                        {{ __('civic_rewards.profile.privacy.private_status') }}
                    @endif
                </p>
            </div>

            <form method="POST" action="{{ route('civic.contributions.leaderboard-privacy') }}" class="mt-5 space-y-4">
                @csrf
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-3.5 hover:bg-slate-50">
                    <input type="checkbox" name="is_public" value="1" @checked(old('is_public', $preference['is_public'])) class="mt-1 h-4 w-4 accent-[#07655d]">
                    <span class="text-sm font-semibold text-[#102f3a]">{{ __('civic_rewards.profile.privacy.toggle_label') }}</span>
                </label>

                <div>
                    <label for="public_display_name" class="block text-sm font-bold text-[#102f3a]">{{ __('civic_rewards.profile.privacy.display_name_label') }}</label>
                    <input
                        id="public_display_name"
                        name="public_display_name"
                        type="text"
                        maxlength="50"
                        value="{{ old('public_display_name', $preference['public_display_name']) }}"
                        placeholder="{{ __('civic_rewards.profile.privacy.display_name_placeholder') }}"
                        class="mt-1.5 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-[#07655d] focus:outline-none focus:ring-2 focus:ring-[#07655d]/20"
                    >
                    <p class="mt-1 text-xs text-slate-500">{{ __('civic_rewards.profile.privacy.display_name_help') }}</p>
                    @error('public_display_name')
                        <p class="mt-1 text-xs font-semibold text-rose-700">{{ $message }}</p>
                    @enderror
                </div>

                <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-[#07655d] px-4 py-2.5 text-sm font-bold text-white transition hover:bg-[#054e48]">
                    {{ __('civic_rewards.profile.privacy.save_cta') }}
                </button>
            </form>
        </section>
    </div>

    <!-- Achievement Notifications Feed -->
    <section class="mt-8 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="notifications-heading">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <h2 id="notifications-heading" class="text-xl font-extrabold text-[#102f3a]">{{ __('civic_rewards.notifications.heading') }}</h2>
                @if ($unreadCount > 0)
                    <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-900">
                        {{ __('civic_rewards.notifications.unread_badge', ['count' => $unreadCount]) }}
                    </span>
                @endif
            </div>
            @if ($unreadCount > 0)
                <form method="POST" action="{{ route('civic.contributions.notifications.read') }}">
                    @csrf
                    <button type="submit" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-[#102f3a] hover:bg-slate-100">
                        {{ __('civic_rewards.notifications.mark_all_read') }}
                    </button>
                </form>
            @endif
        </div>

        <ul class="mt-4 divide-y divide-slate-100">
            @forelse ($notifications as $notification)
                @php
                    $data = $notification->data;
                    $notifType = $data['type'] ?? '';
                @endphp
                <li class="flex flex-wrap items-center justify-between gap-2 py-3 text-sm {{ $notification->read_at === null ? 'font-semibold text-[#102f3a]' : 'text-slate-600' }}">
                    <span>
                        @if ($notifType === 'civic_rewards.badge_earned')
                            {{ __('civic_rewards.notifications.badge_earned', ['badge' => $locale === 'bn' ? ($data['name_bn'] ?? $data['badge_code']) : ($data['name_en'] ?? $data['badge_code'])]) }}
                        @elseif ($notifType === 'civic_rewards.points_earned')
                            {{ __('civic_rewards.notifications.points_earned', ['points' => $data['points'] ?? 0]) }}
                        @elseif ($notifType === 'civic_rewards.point_adjusted')
                            {{ __('civic_rewards.notifications.point_adjusted', ['delta' => ($data['points_delta'] ?? 0) > 0 ? '+'.$data['points_delta'] : ($data['points_delta'] ?? 0)]) }}
                        @else
                            {{ __('civic_rewards.notifications.point_reversed', ['delta' => $data['points_delta'] ?? 0]) }}
                        @endif
                    </span>
                    <time class="text-xs text-slate-400" datetime="{{ $notification->created_at?->toISOString() }}">
                        {{ $notification->created_at?->format('Y-m-d H:i') }} UTC
                    </time>
                </li>
            @empty
                <li class="py-4 text-sm text-slate-500">{{ __('civic_rewards.notifications.empty') }}</li>
            @endforelse
        </ul>
    </section>

    <!-- Private Contribution & Point Ledger History -->
    <section class="mt-8 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="history-heading">
        <h2 id="history-heading" class="text-xl font-extrabold text-[#102f3a]">{{ __('civic_rewards.profile.history.heading') }}</h2>
        <p class="mt-1 text-sm leading-6 text-slate-600">{{ __('civic_rewards.profile.history.intro') }}</p>

        <form method="GET" action="{{ route('civic.contributions') }}" class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
            <div>
                <label for="filter_contribution_type" class="block text-xs font-bold text-slate-600">{{ __('civic_rewards.profile.history.filter_contribution') }}</label>
                <select id="filter_contribution_type" name="contribution_type" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                    <option value="">{{ __('civic_rewards.profile.history.all_options') }}</option>
                    @foreach (\App\Enums\CivicContributionType::cases() as $cType)
                        <option value="{{ $cType->value }}" @selected(($filters['contribution_type'] ?? '') === $cType->value)>{{ $cType->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="filter_transaction_type" class="block text-xs font-bold text-slate-600">{{ __('civic_rewards.profile.history.filter_transaction') }}</label>
                <select id="filter_transaction_type" name="transaction_type" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                    <option value="">{{ __('civic_rewards.profile.history.all_options') }}</option>
                    @foreach (\App\Enums\CivicTransactionType::cases() as $tType)
                        <option value="{{ $tType->value }}" @selected(($filters['transaction_type'] ?? '') === $tType->value)>{{ $tType->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="filter_status" class="block text-xs font-bold text-slate-600">{{ __('civic_rewards.profile.history.filter_status') }}</label>
                <select id="filter_status" name="status" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                    <option value="">{{ __('civic_rewards.profile.history.all_options') }}</option>
                    <option value="active" @selected(($filters['status'] ?? '') === 'active')>{{ __('civic_rewards.statuses.active') }}</option>
                    <option value="reversed" @selected(($filters['status'] ?? '') === 'reversed')>{{ __('civic_rewards.statuses.reversed') }}</option>
                </select>
            </div>
            <div>
                <label for="filter_from_date" class="block text-xs font-bold text-slate-600">{{ __('civic_rewards.profile.history.filter_from') }}</label>
                <input id="filter_from_date" name="from_date" type="date" value="{{ $filters['from_date'] ?? '' }}" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label for="filter_to_date" class="block text-xs font-bold text-slate-600">{{ __('civic_rewards.profile.history.filter_to') }}</label>
                <input id="filter_to_date" name="to_date" type="date" value="{{ $filters['to_date'] ?? '' }}" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div class="flex items-end gap-2">
                <button type="submit" class="inline-flex min-h-10 flex-1 items-center justify-center rounded-xl bg-[#07655d] px-3 py-2 text-sm font-bold text-white hover:bg-[#054e48]">
                    {{ __('civic_rewards.profile.history.apply_filters') }}
                </button>
                <a href="{{ route('civic.contributions') }}" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-100">
                    {{ __('civic_rewards.profile.history.reset_filters') }}
                </a>
            </div>
        </form>

        <div class="mt-5 overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                <thead class="bg-slate-50 text-xs font-bold uppercase tracking-wide text-slate-600">
                    <tr>
                        <th class="px-4 py-3">{{ __('civic_rewards.profile.history.columns.date') }}</th>
                        <th class="px-4 py-3">{{ __('civic_rewards.profile.history.columns.type') }}</th>
                        <th class="px-4 py-3">{{ __('civic_rewards.profile.history.columns.transaction') }}</th>
                        <th class="px-4 py-3">{{ __('civic_rewards.profile.history.columns.points') }}</th>
                        <th class="px-4 py-3">{{ __('civic_rewards.profile.history.columns.status') }}</th>
                        <th class="px-4 py-3">{{ __('civic_rewards.profile.history.columns.note') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($transactions as $tx)
                        <tr>
                            <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $tx->created_at?->format('Y-m-d H:i') }}</td>
                            <td class="px-4 py-3 font-semibold text-[#102f3a]">{{ $tx->contribution_type->label() }}</td>
                            <td class="px-4 py-3">{{ $tx->transaction_type->label() }}</td>
                            <td class="whitespace-nowrap px-4 py-3 font-extrabold {{ $tx->points >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">
                                {{ $tx->points > 0 ? '+'.$tx->points : $tx->points }}
                            </td>
                            <td class="px-4 py-3">
                                <span class="rounded-full px-2.5 py-0.5 text-xs font-bold {{ $tx->status === 'active' ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800' }}">
                                    {{ __('civic_rewards.statuses.'.$tx->status) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-slate-600">
                                {{ __($tx->award_reason) }}
                                @if ($tx->administrator_note)
                                    <span class="block text-xs text-slate-500">{{ $tx->administrator_note }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-sm text-slate-500">{{ __('civic_rewards.profile.history.empty') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($transactions->hasPages())
            <div class="mt-4">{{ $transactions->links() }}</div>
        @endif
    </section>
</section>
@endsection
