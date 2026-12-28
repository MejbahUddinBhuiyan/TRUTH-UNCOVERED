@extends('layouts.admin')

@section('title', __('civic_rewards.admin.page_title').' — Truth Uncovered')

@section('content')
@php
    $locale = app()->getLocale();
@endphp

<section class="space-y-6" aria-labelledby="admin-civic-heading">
    <header class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <p class="text-xs font-extrabold uppercase tracking-wider text-[#07655d]">{{ __('civic_rewards.admin.eyebrow') }}</p>
        <h1 id="admin-civic-heading" class="mt-2 text-2xl font-extrabold text-[#102f3a] sm:text-3xl">{{ __('civic_rewards.admin.title') }}</h1>
        <p class="mt-2 max-w-4xl text-sm leading-6 text-slate-600">{{ __('civic_rewards.admin.subtitle') }}</p>

        <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                <p class="text-xs font-bold uppercase text-slate-500">{{ __('civic_rewards.admin.metrics.pending_follow_ups') }}</p>
                <p class="mt-1 text-2xl font-extrabold text-[#07655d]">{{ $metrics['pending_follow_ups'] }}</p>
            </div>
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                <p class="text-xs font-bold uppercase text-slate-500">{{ __('civic_rewards.admin.metrics.approved_contributions') }}</p>
                <p class="mt-1 text-2xl font-extrabold text-[#102f3a]">{{ $metrics['approved_contributions'] }}</p>
            </div>
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                <p class="text-xs font-bold uppercase text-slate-500">{{ __('civic_rewards.admin.metrics.reversed_rewards') }}</p>
                <p class="mt-1 text-2xl font-extrabold text-amber-800">{{ $metrics['reversed_rewards'] }}</p>
            </div>
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                <p class="text-xs font-bold uppercase text-slate-500">{{ __('civic_rewards.admin.metrics.active_points_circulation') }}</p>
                <p class="mt-1 text-2xl font-extrabold text-[#102f3a]">{{ $metrics['active_points_circulation'] }}</p>
            </div>
        </div>
    </header>

    @if (session('status'))
        <div role="status" class="rounded-2xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-semibold text-emerald-950">
            {{ session('status') }}
        </div>
    @endif

    @if (session('error') || $errors->any())
        <div role="alert" class="rounded-2xl border border-rose-200 bg-rose-50 px-5 py-4 text-sm font-semibold text-rose-950">
            {{ session('error') ?: $errors->first() }}
        </div>
    @endif

    <!-- Submitted Follow-Ups Queue -->
    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="admin-followups-heading">
        <h2 id="admin-followups-heading" class="text-xl font-extrabold text-[#102f3a]">{{ __('civic_rewards.admin.follow_ups_heading') }}</h2>
        <p class="mt-1 text-sm text-slate-600">{{ __('civic_rewards.admin.follow_ups_help') }}</p>

        <div class="mt-5 space-y-4">
            @forelse ($followUps as $followUp)
                <article class="rounded-2xl border border-slate-200 p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="text-sm font-bold text-[#102f3a]">
                            {{ __('civic_rewards.admin.report_label', ['reference' => $followUp->report?->reference ?? $followUp->report?->uuid]) }}
                            &middot;
                            <span class="font-semibold text-slate-600">{{ __('civic_rewards.admin.citizen_label', ['name' => $followUp->user?->name ?? 'Citizen']) }}</span>
                        </div>
                        <span class="rounded-full px-3 py-1 text-xs font-bold {{ $followUp->approval_status === 'approved' ? 'bg-emerald-50 text-emerald-800' : ($followUp->approval_status === 'invalidated' ? 'bg-rose-50 text-rose-800' : 'bg-amber-50 text-amber-800') }}">
                            {{ __('civic_rewards.statuses.'.($followUp->approval_status ?? 'pending')) }}
                        </span>
                    </div>

                    <p class="mt-2 whitespace-pre-line text-sm leading-6 text-slate-700">{{ $followUp->content }}</p>

                    @if (($followUp->approval_status ?? 'pending') === 'pending')
                        <div class="mt-4 grid gap-3 lg:grid-cols-2">
                            <form method="POST" action="{{ route('admin.reports.follow-ups.approve', $followUp) }}" class="space-y-2 rounded-xl border border-emerald-200 bg-emerald-50/40 p-3">
                                @csrf
                                <label class="block text-xs font-bold text-slate-700">{{ __('civic_rewards.admin.reason_label') }}</label>
                                <input type="text" name="reason" minlength="10" maxlength="1000" required placeholder="{{ __('civic_rewards.admin.approve_placeholder') }}" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                                <button type="submit" class="rounded-lg bg-[#07655d] px-4 py-2 text-xs font-bold text-white hover:bg-[#054e48]">
                                    {{ __('civic_rewards.admin.approve_button') }}
                                </button>
                            </form>

                            <form method="POST" action="{{ route('admin.reports.follow-ups.invalidate', $followUp) }}" class="space-y-2 rounded-xl border border-rose-200 bg-rose-50/40 p-3">
                                @csrf
                                <label class="block text-xs font-bold text-slate-700">{{ __('civic_rewards.admin.reason_label') }}</label>
                                <input type="text" name="reason" minlength="10" maxlength="1000" required placeholder="{{ __('civic_rewards.admin.invalidate_placeholder') }}" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                                <button type="submit" class="rounded-lg border border-rose-300 bg-white px-4 py-2 text-xs font-bold text-rose-800 hover:bg-rose-50">
                                    {{ __('civic_rewards.admin.invalidate_button') }}
                                </button>
                            </form>
                        </div>
                    @elseif ($followUp->approval_status === 'approved')
                        <form method="POST" action="{{ route('admin.reports.follow-ups.invalidate', $followUp) }}" class="mt-4 flex flex-wrap items-center gap-2 rounded-xl border border-rose-200 bg-rose-50/40 p-3">
                            @csrf
                            <input type="text" name="reason" minlength="10" maxlength="1000" required placeholder="{{ __('civic_rewards.admin.invalidate_placeholder') }}" class="min-w-[240px] flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                            <button type="submit" class="rounded-lg border border-rose-300 bg-white px-4 py-2 text-xs font-bold text-rose-800 hover:bg-rose-50">
                                {{ __('civic_rewards.admin.reverse_button') }}
                            </button>
                        </form>
                    @endif
                </article>
            @empty
                <p class="rounded-xl bg-slate-50 p-4 text-sm text-slate-600">{{ __('civic_rewards.admin.no_follow_ups') }}</p>
            @endforelse
        </div>
    </section>

    <div class="grid gap-6 lg:grid-cols-2">
        <!-- Manual Point Adjustment -->
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="admin-adjust-heading">
            <h2 id="admin-adjust-heading" class="text-xl font-extrabold text-[#102f3a]">{{ __('civic_rewards.admin.adjust_heading') }}</h2>
            <p class="mt-1 text-sm text-slate-600">{{ __('civic_rewards.admin.adjust_help') }}</p>

            <form method="POST" action="{{ route('admin.civic-contributions.adjust') }}" class="mt-4 space-y-4">
                @csrf
                <div>
                    <label for="adjust_user_id" class="block text-sm font-bold text-[#102f3a]">{{ __('civic_rewards.admin.adjust_user_label') }}</label>
                    <select id="adjust_user_id" name="user_id" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm">
                        @foreach ($citizens as $citizen)
                            <option value="{{ $citizen->getKey() }}">{{ $citizen->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="adjust_points_delta" class="block text-sm font-bold text-[#102f3a]">{{ __('civic_rewards.admin.adjust_delta_label') }}</label>
                    <input id="adjust_points_delta" type="number" name="points_delta" required min="-250" max="250" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm">
                </div>
                <div>
                    <label for="adjust_reason" class="block text-sm font-bold text-[#102f3a]">{{ __('civic_rewards.admin.adjust_reason_label') }}</label>
                    <textarea id="adjust_reason" name="reason" rows="3" minlength="10" maxlength="1000" required class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></textarea>
                </div>
                <button type="submit" class="rounded-xl bg-[#07655d] px-4 py-2.5 text-sm font-bold text-white hover:bg-[#054e48]">
                    {{ __('civic_rewards.admin.adjust_submit') }}
                </button>
            </form>
        </section>

        <!-- Badge Distribution Overview -->
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="admin-badges-heading">
            <h2 id="admin-badges-heading" class="text-xl font-extrabold text-[#102f3a]">{{ __('civic_rewards.admin.badges_overview_heading') }}</h2>
            <div class="mt-4 space-y-3">
                @foreach ($badgeStats as $stat)
                    @php $badge = $stat['badge']; @endphp
                    <div class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 p-3">
                        <div class="flex items-center gap-3">
                            <x-civic-badge-icon :icon="$badge->icon_key" :color="$badge->color_token" :unlocked="true" size="sm" />
                            <div>
                                <p class="text-sm font-bold text-[#102f3a]">{{ $badge->localizedName($locale) }}</p>
                                <p class="text-xs text-slate-500">{{ $badge->localizedRequirement($locale) }}</p>
                            </div>
                        </div>
                        <span class="rounded-full bg-[#e6f4ef] px-3 py-1 text-xs font-bold text-[#07655d]">
                            {{ __('civic_rewards.admin.badge_holders_count', ['count' => $stat['active_holders']]) }}
                        </span>
                    </div>
                @endforeach
            </div>
        </section>
    </div>

    <!-- Published Legal Awareness Articles (+25 pts) -->
    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="admin-articles-heading">
        <h2 id="admin-articles-heading" class="text-xl font-extrabold text-[#102f3a]">{{ __('civic_rewards.admin.articles_heading') }}</h2>
        <p class="mt-1 text-sm text-slate-600">{{ __('civic_rewards.admin.articles_help') }}</p>

        <div class="mt-4 space-y-3">
            @forelse ($publishedArticles as $article)
                @php
                    $approval = $articleApprovals->get($article->civicContributionReference());
                    $approvalStatus = $approval?->approval_status ?? 'pending';
                @endphp
                <article class="rounded-xl border border-slate-200 p-4 text-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="font-bold text-[#102f3a]">
                            {{ $article->localized('title', $locale) }}
                            <span class="font-mono text-xs text-slate-500">({{ $article->civicContributionReference() }})</span>
                        </p>
                        <span class="rounded-full px-2.5 py-0.5 text-xs font-bold {{ $approvalStatus === 'approved' ? 'bg-emerald-50 text-emerald-800' : ($approvalStatus === 'invalidated' ? 'bg-rose-50 text-rose-800' : 'bg-amber-50 text-amber-800') }}">
                            {{ __('civic_rewards.statuses.'.$approvalStatus) }}
                        </span>
                    </div>
                    <p class="mt-1 text-xs text-slate-600">
                        {{ __('civic_rewards.admin.citizen_label', ['name' => $article->author?->name ?? 'Contributor']) }}
                        @if ($article->category)
                            &middot; {{ $article->category->localized('name', $locale) }}
                        @endif
                    </p>
                    @if ($approvalStatus === 'pending')
                        <form method="POST" action="{{ route('admin.civic-contributions.articles.approve', $article) }}" class="mt-3 flex flex-wrap gap-2">
                            @csrf
                            <input type="text" name="reason" minlength="10" maxlength="1000" required placeholder="{{ __('civic_rewards.admin.articles_approve_placeholder') }}" class="min-w-[240px] flex-1 rounded-lg border border-slate-300 px-3 py-1.5 text-xs">
                            <button type="submit" class="rounded-lg bg-[#07655d] px-3 py-1.5 text-xs font-bold text-white hover:bg-[#054e48]">
                                {{ __('civic_rewards.admin.articles_approve_button') }}
                            </button>
                        </form>
                    @endif
                </article>
            @empty
                <p class="rounded-xl bg-slate-50 p-4 text-sm text-slate-600">{{ __('civic_rewards.admin.no_articles') }}</p>
            @endforelse
        </div>
    </section>

    <!-- Approvals & Reversals Ledger -->
    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="admin-approvals-heading">
        <h2 id="admin-approvals-heading" class="text-xl font-extrabold text-[#102f3a]">{{ __('civic_rewards.admin.approvals_heading') }}</h2>
        <div class="mt-4 space-y-3">
            @forelse ($approvals as $approval)
                <div class="rounded-xl border border-slate-200 p-4 text-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="font-bold text-[#102f3a]">
                            {{ $approval->contribution_type->label() }} &middot; <span class="font-mono text-xs">{{ $approval->contribution_reference }}</span>
                        </p>
                        <span class="rounded-full px-2.5 py-0.5 text-xs font-bold {{ $approval->approval_status === 'approved' ? 'bg-emerald-50 text-emerald-800' : 'bg-rose-50 text-rose-800' }}">
                            {{ __('civic_rewards.statuses.'.$approval->approval_status) }}
                        </span>
                    </div>
                    <p class="mt-1 text-xs text-slate-600">{{ __('civic_rewards.admin.citizen_label', ['name' => $approval->user?->name ?? 'Citizen']) }}</p>
                    @if ($approval->approval_status === 'approved')
                        <form method="POST" action="{{ route('admin.civic-contributions.invalidate', $approval->uuid) }}" class="mt-3 flex flex-wrap gap-2">
                            @csrf
                            <input type="text" name="reason" minlength="10" maxlength="1000" required placeholder="{{ __('civic_rewards.admin.invalidate_placeholder') }}" class="min-w-[240px] flex-1 rounded-lg border border-slate-300 px-3 py-1.5 text-xs">
                            <button type="submit" class="rounded-lg border border-rose-300 bg-white px-3 py-1.5 text-xs font-bold text-rose-800 hover:bg-rose-50">
                                {{ __('civic_rewards.admin.reverse_button') }}
                            </button>
                        </form>
                    @endif
                </div>
            @empty
                <p class="rounded-xl bg-slate-50 p-4 text-sm text-slate-600">{{ __('civic_rewards.admin.no_approvals') }}</p>
            @endforelse
        </div>
        @if ($approvals->hasPages())
            <div class="mt-4">{{ $approvals->links() }}</div>
        @endif
    </section>

    <!-- Recent Transactions -->
    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="admin-transactions-heading">
        <h2 id="admin-transactions-heading" class="text-xl font-extrabold text-[#102f3a]">{{ __('civic_rewards.admin.transactions_heading') }}</h2>
        <div class="mt-4 overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                <thead class="bg-slate-50 text-xs font-bold uppercase text-slate-600">
                    <tr>
                        <th class="px-3 py-2">{{ __('civic_rewards.profile.history.columns.date') }}</th>
                        <th class="px-3 py-2">{{ __('civic_rewards.admin.adjust_user_label') }}</th>
                        <th class="px-3 py-2">{{ __('civic_rewards.profile.history.columns.type') }}</th>
                        <th class="px-3 py-2">{{ __('civic_rewards.profile.history.columns.points') }}</th>
                        <th class="px-3 py-2">{{ __('civic_rewards.profile.history.columns.note') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($transactions as $tx)
                        <tr>
                            <td class="whitespace-nowrap px-3 py-2 text-xs text-slate-500">{{ $tx->created_at?->format('Y-m-d H:i') }}</td>
                            <td class="px-3 py-2 font-semibold">{{ $tx->user?->name ?? 'Citizen' }}</td>
                            <td class="px-3 py-2">{{ $tx->contribution_type->label() }}</td>
                            <td class="px-3 py-2 font-bold {{ $tx->points >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">{{ $tx->points > 0 ? '+'.$tx->points : $tx->points }}</td>
                            <td class="px-3 py-2 text-xs text-slate-600">{{ $tx->administrator_note ?? __($tx->award_reason) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-3 py-4 text-center text-sm text-slate-500">{{ __('civic_rewards.admin.no_transactions') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</section>
@endsection
