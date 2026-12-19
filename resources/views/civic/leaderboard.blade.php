@extends('layouts.site')

@section('title', __('civic_rewards.leaderboard.page_title'))

@section('content')
@php
    $locale = app()->getLocale();
    $collection = $leaders->getCollection();
    $podium = $leaders->currentPage() === 1 ? $collection->take(3) : collect();
@endphp

<section class="mx-auto max-w-7xl px-5 py-12" aria-labelledby="leaderboard-heading">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="max-w-3xl">
            <p class="text-sm font-bold uppercase tracking-wider text-[#07655d]">{{ __('civic_rewards.leaderboard.eyebrow') }}</p>
            <h1 id="leaderboard-heading" class="mt-2 text-3xl font-extrabold text-[#102f3a] sm:text-4xl">{{ __('civic_rewards.leaderboard.title') }}</h1>
            <p class="mt-3 leading-7 text-slate-600">{{ __('civic_rewards.leaderboard.subtitle') }}</p>
        </div>

        @auth
            @if (! auth()->user()->isAdmin())
                <a href="{{ route('civic.contributions') }}" class="inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-4 py-2.5 text-sm font-bold text-white transition hover:bg-[#054e48]">
                    {{ __('civic_rewards.leaderboard.manage_privacy') }}
                </a>
            @endif
        @endauth
    </div>

    @if ($ownSummary)
        <div class="mt-6 rounded-2xl border {{ $ownSummary['is_public'] ? 'border-[#b7ddd0] bg-[#f7fbf8]' : 'border-slate-200 bg-white' }} p-4 text-sm font-semibold text-[#102f3a]">
            @if ($ownSummary['is_public'] && $ownSummary['rank'])
                {{ __('civic_rewards.leaderboard.own_rank_banner', ['rank' => $ownSummary['rank'], 'points' => $ownSummary['total_points']]) }}
            @else
                {{ __('civic_rewards.leaderboard.own_private_banner') }}
            @endif
        </div>
    @endif

    @if ($podium->isNotEmpty())
        <section class="mt-8" aria-labelledby="podium-heading">
            <h2 id="podium-heading" class="text-xl font-extrabold text-[#102f3a]">{{ __('civic_rewards.leaderboard.podium_heading') }}</h2>
            <div class="mt-4 grid gap-4 md:grid-cols-3">
                @foreach ($podium as $leader)
                    <article class="rounded-2xl border border-[#dcece0] bg-white p-6 shadow-sm">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="text-xs font-extrabold uppercase tracking-wider text-[#07655d]">#{{ $leader['rank'] }}</p>
                                <h3 class="mt-1 break-words text-lg font-extrabold text-[#102f3a]">{{ $leader['display_name'] }}</h3>
                            </div>
                            @if ($leader['highest_badge'])
                                <x-civic-badge-icon :icon="$leader['highest_badge']['icon_key']" :color="$leader['highest_badge']['color_token']" :unlocked="true" size="sm" />
                            @endif
                        </div>
                        <p class="mt-4 text-2xl font-extrabold text-[#07655d]">{{ __('civic_rewards.leaderboard.points_unit', ['points' => $leader['total_points']]) }}</p>
                        <p class="mt-1 text-xs font-semibold text-slate-500">
                            {{ trans_choice('civic_rewards.leaderboard.badge_count', $leader['badge_count'], ['count' => $leader['badge_count']]) }}
                        </p>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    <!-- Ranked Table -->
    <section class="mt-8 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="ranked-table-heading">
        <h2 id="ranked-table-heading" class="text-xl font-extrabold text-[#102f3a]">{{ __('civic_rewards.leaderboard.table_heading') }}</h2>

        @if ($collection->isEmpty())
            <div class="mt-5 rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-8 text-center">
                <h3 class="text-lg font-bold text-[#102f3a]">{{ __('civic_rewards.leaderboard.empty_title') }}</h3>
                <p class="mt-2 text-sm text-slate-600">{{ __('civic_rewards.leaderboard.empty_text') }}</p>
            </div>
        @else
            <div class="mt-5 overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-xs font-bold uppercase tracking-wide text-slate-600">
                        <tr>
                            <th class="px-4 py-3">{{ __('civic_rewards.leaderboard.columns.rank') }}</th>
                            <th class="px-4 py-3">{{ __('civic_rewards.leaderboard.columns.contributor') }}</th>
                            <th class="px-4 py-3">{{ __('civic_rewards.leaderboard.columns.badges') }}</th>
                            <th class="px-4 py-3">{{ __('civic_rewards.leaderboard.columns.points') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($collection as $leader)
                            <tr>
                                <td class="px-4 py-3.5 font-extrabold text-[#07655d]">#{{ $leader['rank'] }}</td>
                                <td class="px-4 py-3.5 font-bold text-[#102f3a]">{{ $leader['display_name'] }}</td>
                                <td class="px-4 py-3.5 text-slate-600">
                                    <span class="inline-flex items-center gap-2">
                                        @if ($leader['highest_badge'])
                                            <x-civic-badge-icon :icon="$leader['highest_badge']['icon_key']" :color="$leader['highest_badge']['color_token']" :unlocked="true" size="sm" />
                                        @endif
                                        <span>{{ trans_choice('civic_rewards.leaderboard.badge_count', $leader['badge_count'], ['count' => $leader['badge_count']]) }}</span>
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 font-extrabold text-[#102f3a]">{{ __('civic_rewards.leaderboard.points_unit', ['points' => $leader['total_points']]) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($leaders->hasPages())
                <div class="mt-4">{{ $leaders->links() }}</div>
            @endif
        @endif
    </section>

    <!-- How Points Work + Privacy Guarantee -->
    <div class="mt-8 grid gap-6 md:grid-cols-2">
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-lg font-extrabold text-[#102f3a]">{{ __('civic_rewards.leaderboard.how_it_works_title') }}</h2>
            <ul class="mt-3 space-y-2 text-sm leading-6 text-slate-600">
                <li>&bull; {{ __('civic_rewards.leaderboard.how_it_works_follow_up', ['points' => $followUpPoints]) }}</li>
                <li>&bull; {{ __('civic_rewards.leaderboard.how_it_works_article', ['points' => $articlePoints]) }}</li>
            </ul>
        </section>
        <section class="rounded-2xl border border-[#dcece0] bg-[#f7fbf8] p-6 shadow-sm">
            <h2 class="text-lg font-extrabold text-[#102f3a]">{{ __('civic_rewards.leaderboard.privacy_notice_title') }}</h2>
            <p class="mt-3 text-sm leading-6 text-slate-700">{{ __('civic_rewards.leaderboard.privacy_notice_body') }}</p>
        </section>
    </div>
</section>
@endsection
