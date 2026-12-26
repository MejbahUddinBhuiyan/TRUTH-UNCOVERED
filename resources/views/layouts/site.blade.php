<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">

<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >

    <title>@yield('title', 'Truth Uncovered')</title>

    <meta
        name="description"
        content="@yield('meta_description', 'Truth Uncovered — a privacy-focused civic reporting platform for Bangladesh.')"
    >

    {{-- Page-specific metadata (e.g. canonical / Open Graph for published Impact Stories). --}}
    @stack('meta')

    <!-- Progressive Web App metadata -->

    <meta name="theme-color" content="#07655d">

    <meta name="mobile-web-app-capable" content="yes">

    <meta name="apple-mobile-web-app-capable" content="yes">

    <meta
        name="apple-mobile-web-app-status-bar-style"
        content="default"
    >

    <link
        rel="manifest"
        href="{{ asset('manifest.webmanifest') }}"
    >

    <link
        rel="icon"
        type="image/png"
        href="{{ asset('icons/icon-192.png') }}"
    >

    <link
        rel="apple-touch-icon"
        href="{{ asset('icons/icon-192.png') }}"
    >

    <!-- Existing Vite assets -->

    @if (
        file_exists(public_path('build/manifest.json')) ||
        file_exists(public_path('hot'))
    )
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
    <link rel="stylesheet" href="{{ asset('notifications.css') }}">
</head>

@php
    $legalUnreadNotificationCount = auth()->check()
        ? auth()->user()->unreadNotifications()
            ->where('type', \App\Notifications\LegalAwareness\ArticlePublishedNotification::class)
            ->count()
        : 0;
@endphp

<body class="min-h-screen bg-[#f5f9f6] font-sans text-[#102f3a]">

    <!-- Development notice -->
    <div class="bg-[#0c2b37] px-4 py-2 text-center text-xs text-white">

        <span class="font-semibold text-amber-300">
            {{ __('ui.preview') }}
        </span>

        <span class="text-slate-200">
            — {{ __('ui.preview_message') }}
        </span>

    </div>

    <!-- Navbar -->
    <header class="relative z-30 border-b border-slate-200 bg-white">

        <div class="mx-auto flex max-w-7xl items-center
                    justify-between gap-4 px-5 py-5 xl:flex-wrap">

            <div class="flex min-w-0 items-center gap-3">
                @include('partials.corner-back-arrow', ['fallback' => route('home')])

                <!-- Branding -->
                <a
                    href="{{ route('home') }}"
                    class="flex min-w-0 items-center gap-3"
                    aria-label="Truth Uncovered — Home"
                >

                <!-- Shield logo -->
                <div class="flex h-12 w-12 shrink-0 items-center
                            justify-center rounded-2xl bg-[#07655d]
                            shadow-md shadow-emerald-900/15">

                    <svg
                        xmlns="http://www.w3.org/2000/svg"
                        viewBox="0 0 40 40"
                        class="h-9 w-9"
                        fill="none"
                        stroke="white"
                        stroke-width="2.5"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path
                            d="M20 4 L32 9 V19
                               C32 27 27 33 20 36
                               C13 33 8 27 8 19 V9 Z"
                        />

                        <path d="M14 20 L18 24 L26 15"/>
                    </svg>
                </div>

                <!-- Project name -->
                <div class="min-w-0">

                    <div class="text-lg font-extrabold tracking-tight">
                        Truth Uncovered
                    </div>

                    <div class="text-[10px] font-semibold uppercase
                                tracking-[0.17em] text-slate-500">
                        {{ __('ui.brand_tagline') }}
                    </div>

                </div>

                <!-- Bangladesh flag -->
                <x-bd-flag class="ml-1 hidden h-5 w-8 sm:block"/>

            </a>
            </div>

            <!-- Desktop right-side controls -->
            <div class="hidden items-center gap-3 xl:flex">

                @auth
                    <a
                        href="{{ route('legal.notifications.index') }}"
                        class="relative rounded-xl px-3 py-2 text-sm font-bold text-[#07655d] hover:bg-slate-100"
                        aria-label="{{ __('legal.notifications.nav') }}@if ($legalUnreadNotificationCount > 0), {{ __('legal.notifications.unread_count', ['count' => $legalUnreadNotificationCount]) }}@endif"
                    >
                        <svg class="inline h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>
                        </svg>
                        <span>{{ __('legal.notifications.nav') }}</span>
                        @if ($legalUnreadNotificationCount > 0)
                            <span class="ml-1 rounded-full bg-[#07655d] px-2 py-1 text-xs text-white">{{ $legalUnreadNotificationCount }}</span>
                        @endif
                    </a>
                @endauth

                <!-- Language switch -->
                <form
                    method="POST"
                    action="{{ route('language.update') }}"
                    class="flex items-center gap-1 rounded-xl
                           border border-slate-200 bg-slate-50 p-1"
                    aria-label="{{ __('ui.language') }}"
                >
                    @csrf

                    <button
                        type="submit"
                        name="locale"
                        value="en"
                        aria-pressed="{{ app()->getLocale() === 'en' ? 'true' : 'false' }}"
                        class="rounded-lg px-3 py-2 text-xs font-bold
                               {{ app()->getLocale() === 'en'
                                   ? 'bg-[#07655d] text-white'
                                   : 'text-slate-600 hover:bg-white' }}"
                    >
                        EN
                    </button>

                    <button
                        type="submit"
                        name="locale"
                        value="bn"
                        aria-pressed="{{ app()->getLocale() === 'bn' ? 'true' : 'false' }}"
                        class="rounded-lg px-3 py-2 text-xs font-bold
                               {{ app()->getLocale() === 'bn'
                                   ? 'bg-[#07655d] text-white'
                                   : 'text-slate-600 hover:bg-white' }}"
                    >
                        বাংলা
                    </button>
                </form>

                <!-- Authentication navigation -->
                @guest

                    <a
                        href="{{ route('login') }}"
                        class="rounded-xl px-4 py-3 text-sm
                               font-bold text-[#07655d]
                               hover:bg-slate-100"
                    >
                        {{ __('ui.login') }}
                    </a>

                    <a
                        href="{{ route('register') }}"
                        class="rounded-xl bg-[#07655d]
                               px-5 py-3 text-sm font-bold
                               text-white hover:bg-[#054f49]"
                    >
                        {{ __('ui.sign_up') }}
                    </a>

                @else

                    <a
                        href="{{ auth()->user()->isAdmin() ? route('admin.dashboard') : route('dashboard') }}"
                        class="rounded-xl px-4 py-3 text-sm
                               font-bold text-[#07655d]
                               hover:bg-slate-100"
                    >
                        {{ __('ui.dashboard') }}
                    </a>

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf

                        <button
                            type="submit"
                            class="rounded-xl bg-[#07655d]
                                   px-5 py-3 text-sm font-bold
                                   text-white hover:bg-[#054f49]"
                        >
                            {{ __('ui.logout') }}
                        </button>
                    </form>

                @endguest

            </div>

            <!-- Desktop navigation -->
            <nav
                class="hidden w-full min-w-0 flex-wrap items-center
                       justify-center gap-x-5 gap-y-3 text-sm
                       font-semibold text-slate-600 xl:flex"
                aria-label="Main navigation"
            >

                <a
                    href="{{ route('home') }}"
                    class="hover:text-[#07655d]"
                >
                    {{ __('ui.home') }}
                </a>

                <a
                    href="{{ route('home') }}#how-it-works"
                    class="hover:text-[#07655d]"
                >
                    {{ __('ui.how_it_works') }}
                </a>

                <a
                    href="{{ route('home') }}#privacy"
                    class="hover:text-[#07655d]"
                >
                    {{ __('ui.privacy') }}
                </a>

                <a
                    href="{{ route('public-reports.index') }}"
                    class="hover:text-[#07655d]"
                >
                    {{ __('ui.public_reports') }}
                </a>

                <a href="{{ route('analytics.index') }}" class="hover:text-[#07655d]" @if(request()->routeIs('analytics.index')) aria-current="page" @endif>
                    {{ __('analytics.nav') }}
                </a>

                <a
                    href="{{ route('impact-stories.index') }}"
                    class="hover:text-[#07655d]"
                    @if(request()->routeIs('impact-stories.*')) aria-current="page" @endif
                >
                    {{ __('impact.nav_public') }}
                </a>

                <a
                    href="{{ route('legal.public.index') }}"
                    class="hover:text-[#07655d]"
                    @if(request()->routeIs('legal.public.*')) aria-current="page" @endif
                >
                    {{ __('legal.public.nav') }}
                </a>

                <a
                    href="{{ route('trust.dashboard') }}"
                    class="hover:text-[#07655d]"
                >
                    {{ __('trust.nav') }}
                </a>

                <a href="{{ route('heatmap.index') }}" class="hover:text-[#07655d]" @if(request()->routeIs('heatmap.index')) aria-current="page" @endif>
                    {{ __('heatmap.nav') }}
                </a>

                <a href="{{ route('leaderboard.index') }}" class="hover:text-[#07655d]" @if(request()->routeIs('leaderboard.index')) aria-current="page" @endif>
                    {{ __('civic_rewards.nav.leaderboard') }}
                </a>

                @auth
                    @if (! auth()->user()->isAdmin())
                        <a
                            href="{{ route('civic.contributions') }}"
                            class="hover:text-[#07655d]"
                            @if(request()->routeIs('civic.contributions')) aria-current="page" @endif
                        >
                            {{ __('civic_rewards.nav.my_contributions') }}
                        </a>
                    @endif
                    @if (auth()->user()->isApprovedContributor())
                        <a
                            href="{{ route('legal.contributor.articles.index') }}"
                            class="hover:text-[#07655d]"
                        >
                            {{ __('legal.contributor.dashboard') }}
                        </a>
                    @endif

                    <a href="{{ route('legal.followed-topics.index') }}" class="hover:text-[#07655d]">
                        {{ __('legal.topics.my_followed') }}
                    </a>

                    <a
                        href="{{ route('reports.create') }}"
                        class="hover:text-[#07655d]"
                    >
                        {{ __('ui.report_incident') }}
                    </a>

                    <a
                        href="{{ route('reports.index') }}"
                        class="hover:text-[#07655d]"
                    >
                        {{ __('ui.my_reports') }}
                    </a>
                @endauth

            </nav>

            <!-- Mobile navigation -->
            <details class="relative xl:hidden">

                <summary
                    class="cursor-pointer rounded-lg border
                           border-slate-200 px-4 py-2
                           text-sm font-semibold"
                >
                    {{ __('ui.menu') }}
                </summary>

                <nav
                    class="absolute right-0 z-40 mt-3 flex w-64
                           flex-col gap-4 rounded-xl border
                           border-slate-200 bg-white p-5
                           text-sm shadow-xl"
                    aria-label="Mobile navigation"
                >

                    <a href="{{ route('home') }}">
                        {{ __('ui.home') }}
                    </a>

                    <a href="{{ route('home') }}#how-it-works">
                        {{ __('ui.how_it_works') }}
                    </a>

                    <a href="{{ route('home') }}#privacy">
                        {{ __('ui.privacy') }}
                    </a>

                    <a href="{{ route('public-reports.index') }}">
                        {{ __('ui.public_reports') }}
                    </a>

                    <a href="{{ route('analytics.index') }}" @if(request()->routeIs('analytics.index')) aria-current="page" @endif>
                        {{ __('analytics.nav') }}
                    </a>

                    <a href="{{ route('impact-stories.index') }}" @if(request()->routeIs('impact-stories.*')) aria-current="page" @endif>
                        {{ __('impact.nav_public') }}
                    </a>

                    <a href="{{ route('legal.public.index') }}" @if(request()->routeIs('legal.public.*')) aria-current="page" @endif>
                        {{ __('legal.public.nav') }}
                    </a>

                    <a href="{{ route('trust.dashboard') }}">
                        {{ __('trust.nav') }}
                    </a>

                    <a href="{{ route('heatmap.index') }}" @if(request()->routeIs('heatmap.index')) aria-current="page" @endif>
                        {{ __('heatmap.nav') }}
                    </a>

                    <a href="{{ route('leaderboard.index') }}" @if(request()->routeIs('leaderboard.index')) aria-current="page" @endif>
                        {{ __('civic_rewards.nav.leaderboard') }}
                    </a>

                    @auth
                        @if (! auth()->user()->isAdmin())
                            <a href="{{ route('civic.contributions') }}" @if(request()->routeIs('civic.contributions')) aria-current="page" @endif>
                                {{ __('civic_rewards.nav.my_contributions') }}
                            </a>
                        @endif
                        @if (auth()->user()->isApprovedContributor())
                            <a href="{{ route('legal.contributor.articles.index') }}">
                                {{ __('legal.contributor.dashboard') }}
                            </a>
                        @endif

                        <a href="{{ route('legal.followed-topics.index') }}">
                            {{ __('legal.topics.my_followed') }}
                        </a>

                        <a href="{{ route('legal.notifications.index') }}">
                            {{ __('legal.notifications.nav') }}
                            @if ($legalUnreadNotificationCount > 0)
                                <span class="rounded-full bg-[#07655d] px-2 py-1 text-xs text-white">{{ $legalUnreadNotificationCount }}</span>
                            @endif
                        </a>

                        <a href="{{ route('reports.create') }}">
                            {{ __('ui.report_incident') }}
                        </a>

                        <a href="{{ route('reports.index') }}">
                            {{ __('ui.my_reports') }}
                        </a>
                    @endauth

                    <!-- Mobile language selector -->
                    <form
                        method="POST"
                        action="{{ route('language.update') }}"
                        class="flex gap-2 border-t border-slate-200 pt-4"
                    >
                        @csrf

                        <button
                            type="submit"
                            name="locale"
                            value="en"
                            aria-pressed="{{ app()->getLocale() === 'en' ? 'true' : 'false' }}"
                            class="flex-1 rounded-lg px-3 py-2
                                   text-center font-bold
                                   {{ app()->getLocale() === 'en'
                                       ? 'bg-[#07655d] text-white'
                                       : 'bg-slate-100 text-slate-700' }}"
                        >
                            EN
                        </button>

                        <button
                            type="submit"
                            name="locale"
                            value="bn"
                            aria-pressed="{{ app()->getLocale() === 'bn' ? 'true' : 'false' }}"
                            class="flex-1 rounded-lg px-3 py-2
                                   text-center font-bold
                                   {{ app()->getLocale() === 'bn'
                                       ? 'bg-[#07655d] text-white'
                                       : 'bg-slate-100 text-slate-700' }}"
                        >
                            বাংলা
                        </button>
                    </form>

                    <div class="border-t border-slate-200"></div>

                    @guest

                        <a
                            href="{{ route('login') }}"
                            class="font-bold text-[#07655d]"
                        >
                            {{ __('ui.login') }}
                        </a>

                        <a
                            href="{{ route('register') }}"
                            class="rounded-xl bg-[#07655d]
                                   px-4 py-3 text-center
                                   font-bold text-white"
                        >
                            {{ __('ui.sign_up') }}
                        </a>

                    @else

                        <a
                            href="{{ auth()->user()->isAdmin() ? route('admin.dashboard') : route('dashboard') }}"
                            class="font-bold text-[#07655d]"
                        >
                            {{ auth()->user()->isAdmin() ? __('ui.admin_dashboard') : __('ui.dashboard') }}
                        </a>

                        <form
                            method="POST"
                            action="{{ route('logout') }}"
                        >
                            @csrf

                            <button
                                type="submit"
                                class="w-full rounded-xl bg-[#07655d]
                                       px-4 py-3 font-bold text-white"
                            >
                                {{ __('ui.logout') }}
                            </button>
                        </form>

                    @endguest

                </nav>
            </details>

        </div>
    </header>

    <!-- Page content -->
    <main id="main-content">
        @yield('content')
    </main>

    <!-- Shared footer -->
    <footer class="border-t border-slate-200 bg-white">

        <div class="mx-auto flex max-w-7xl flex-col
                    gap-6 px-5 py-10 md:flex-row
                    md:items-center md:justify-between">

            <div class="space-y-2">

                <div class="flex items-center gap-3">
                    <x-bd-flag class="h-5 w-8"/>

                    <p class="font-extrabold text-[#07655d]">
                        Truth Uncovered
                    </p>
                </div>

                <p class="text-sm text-slate-500">
                    {{ __('ui.footer_description') }}
                </p>

                <p class="text-xs text-slate-400">
                    {{ __('ui.footer_course') }}
                </p>

            </div>

            <div class="max-w-md">

                <p class="text-xs leading-6 text-slate-500">
                    {{ __('ui.footer_notice') }}
                </p>

                <p class="mt-3 text-xs text-slate-400">
                    &copy; {{ date('Y') }} Truth Uncovered.
                    {{ __('ui.rights') }}
                </p>

            </div>

        </div>
    </footer>

    @include('partials.toast-flash')
    @include('cases._messages')
    {{-- Page-specific scripts (e.g. Impact Story sharing). --}}
    @stack('scripts')
</body>
</html>
