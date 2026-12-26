
@extends('layouts.site')
@use('App\Support\CasePresentation')

@section('title', __('dashboard.page_title'))

@section('content')

<section data-case-list-page data-case-login-url="{{ route('login') }}" class="mx-auto max-w-7xl px-5 py-16">

    <!-- Dashboard heading -->
    <p class="text-sm font-bold uppercase tracking-wider
              text-[#07655d]">
        {{ __('dashboard.eyebrow') }}
    </p>

    <h1 class="mt-3 text-3xl font-extrabold sm:text-4xl">
        {{ __('dashboard.welcome', [
            'name' => auth()->user()->name
        ]) }}
    </h1>

    <p class="mt-4 text-slate-600">
        {{ __('dashboard.description') }}
    </p>

    <div class="mt-6">
        @include('reports.partials.moderation-notices')
    </div>

    <!-- Dashboard cards -->
    <div class="mt-10 grid gap-6 md:grid-cols-2">

        <!-- Account information -->
        <div class="rounded-2xl border border-slate-200
                    bg-white p-7 shadow-sm">

            <h2 class="text-xl font-bold">
                {{ __('dashboard.account_heading') }}
            </h2>

            <p class="mt-5 text-sm text-slate-500">
                {{ __('dashboard.registered_name') }}
            </p>

            <p class="mt-1 font-semibold break-words">
                {{ auth()->user()->name }}
            </p>

            {{-- Verified Citizen badge (Member-3) --}}
            <x-verified-citizen-badge :user="auth()->user()" class="mt-3" />

            <p class="mt-5 text-sm text-slate-500">
                {{ __('dashboard.email_address') }}
            </p>

            <p class="mt-1 font-semibold break-all">
                {{ auth()->user()->email }}
            </p>

        </div>

        <!-- Reporting workspace -->
        <div class="rounded-2xl border border-slate-200
                    bg-white p-7 shadow-sm">

            <h2 class="text-xl font-bold">
                {{ __('dashboard.workspace_heading') }}
            </h2>

            <p class="mt-4 leading-7 text-slate-600">
                {{ __('dashboard.workspace_description') }}
            </p>

            <p class="mt-5 text-sm font-semibold
                      text-[#07655d]">
                {{ __('dashboard.account_status') }}
            </p>

            @php
                $userDraftCount = auth()->user()->reports()->where('status', 'draft')->count();
                $userSubmittedCount = auth()->user()->reports()->where('status', '!=', 'draft')->count();
            @endphp

            <div class="mt-4 flex flex-wrap gap-3 text-xs font-bold">
                <span class="rounded-full bg-slate-100 px-3 py-1.5 text-slate-700">
                    {{ __('dashboard.drafts_count', ['count' => $userDraftCount]) }}
                </span>
                <span class="rounded-full bg-[#e6f4ef] px-3 py-1.5 text-[#07655d]">
                    {{ __('dashboard.submitted_count', ['count' => $userSubmittedCount]) }}
                </span>
            </div>

            <div class="mt-6 flex flex-wrap gap-3">
                <a
                    href="{{ route('reports.create') }}"
                    class="inline-flex items-center justify-center rounded-xl
                           bg-[#07655d] px-5 py-3 text-sm font-bold text-white
                           transition hover:bg-[#054f49]"
                >
                    {{ __('dashboard.create_report_cta') }} &rarr;
                </a>

                <a
                    href="{{ route('reports.index') }}"
                    class="inline-flex items-center justify-center rounded-xl
                           border border-slate-300 bg-white px-5 py-3 text-sm
                           font-bold text-[#102f3a] transition hover:border-[#07655d]"
                >
                    {{ __('dashboard.my_reports_cta') }}
                </a>

                <!-- Public Report Directory navigation -->
                <a
                    href="{{ route('public-reports.index') }}"
                    class="inline-flex items-center justify-center rounded-xl
                           border border-slate-200 bg-slate-50 px-5 py-3
                           text-sm font-bold text-slate-700 transition hover:bg-slate-100"
                >
                    {{ __('dashboard.browse_public_reports') }}
                </a>
            </div>

        </div>

    </div>

    <section class="mt-10 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7" aria-labelledby="dashboard-cases-heading">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="dashboard-cases-heading" class="text-2xl font-extrabold text-[#102f3a]">{{ __('cases.ui.recent_cases') }}</h2>
            <a href="{{ route('reports.index') }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg px-2 font-bold text-[#07655d] hover:underline">
                {{ __('cases.ui.all_reports') }}
                <span aria-hidden="true">&rarr;</span>
            </a>
        </div>
        <p class="mt-3 leading-7 text-slate-600">{{ __('cases.ui.recent_cases_help') }}</p>
        @forelse ($recentCases as $caseReport)
            <article class="mt-5 rounded-2xl border border-[#dcece0] bg-[#f7fbf8] p-5" data-dashboard-case>
                <div class="flex flex-wrap items-start justify-between gap-5">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold text-slate-600">{{ __('cases.ui.reference') }}: <span class="break-all font-mono text-[#102f3a]">{{ $caseReport->reference }}</span></p>
                        <h3 class="mt-2 break-words text-lg font-extrabold text-[#102f3a]">{{ $caseReport->title }}</h3>
                        <p class="mt-3 font-bold leading-7 text-[#07655d]">{{ __('cases.ui.current_stage') }}: {{ $caseReport->effectiveCaseStage()?->label() }}</p>
                        @if (in_array($caseReport->status->value, ['under_review', 'needs_info', 'rejected'], true))
                            <p class="mt-1 font-semibold text-slate-700">{{ $caseReport->status->label() }}</p>
                        @endif
                        <p class="mt-2 text-sm leading-6 text-slate-600">{{ __('cases.ui.last_updated') }}: {{ CasePresentation::date(CasePresentation::lastUpdated($caseReport)) }}</p>
                    </div>
                    <a href="{{ route('reports.case', $caseReport) }}" class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-[#07655d] px-5 py-3 text-base font-bold text-white hover:bg-[#054f49] sm:w-auto" data-track-case>
                        @include('cases._icon', ['icon' => 'case_stage_changed'])
                        {{ __('cases.ui.track_case') }}
                    </a>
                </div>
            </article>
        @empty
            <p class="mt-5 rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-6 leading-7 text-slate-600" data-dashboard-cases-empty>{{ __('cases.ui.no_cases') }}</p>
        @endforelse
    </section>

    {{-- Civic Points & Achievement Badges summary --}}
    @if (! auth()->user()->isAdmin())
        @php
            $civicPoints = auth()->user()->civicPointsTotal();
            $civicBadgesCount = auth()->user()->activeUserBadges()->count();
        @endphp
        <section class="mt-8 rounded-3xl border border-[#dcece0] bg-white p-6 shadow-sm" aria-labelledby="dashboard-civic-heading">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 id="dashboard-civic-heading" class="text-xl font-extrabold text-[#102f3a]">{{ __('civic_rewards.profile.dashboard_card_title') }}</h2>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-600">{{ __('civic_rewards.profile.dashboard_card_hint') }}</p>
                    <div class="mt-3 flex flex-wrap gap-3 text-xs font-bold">
                        <span class="rounded-full bg-[#e6f4ef] px-3 py-1.5 text-[#07655d]">{{ __('civic_rewards.profile.cards.total_points') }}: {{ $civicPoints }}</span>
                        <span class="rounded-full bg-slate-100 px-3 py-1.5 text-slate-700">{{ __('civic_rewards.profile.cards.earned_badges') }}: {{ $civicBadgesCount }}</span>
                    </div>
                </div>
                <div class="flex flex-wrap gap-3">
                    <a href="{{ route('civic.contributions') }}" class="inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-4 py-2.5 text-sm font-bold text-white transition hover:bg-[#054e48]">
                        {{ __('civic_rewards.profile.dashboard_cta') }} &rarr;
                    </a>
                    <a href="{{ route('leaderboard.index') }}" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold text-[#102f3a] transition hover:bg-slate-100">
                        {{ __('civic_rewards.nav.leaderboard') }}
                    </a>
                </div>
            </div>
        </section>
    @endif

    {{-- Verified Citizen badge status (Member-3) --}}
    @include('citizen.verification.partials._dashboard-card')

    <div class="mt-8">
        @include('reports.partials._offline-recovery')
    </div>

    <!-- Logout -->
    <form
        method="POST"
        action="{{ route('logout') }}"
        class="mt-10"
    >
        @csrf

        <button
            type="submit"
            class="rounded-xl border border-slate-300
                   bg-white px-6 py-3 font-bold
                   hover:bg-slate-100"
        >
            {{ __('dashboard.sign_out') }}
        </button>

    </form>

</section>

@endsection
