
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>@yield('title', 'Truth Uncovered')</title>

    <meta
        name="description"
        content="Truth Uncovered — a privacy-focused civic reporting platform for Bangladesh."
    >

    @if (
        file_exists(public_path('build/manifest.json')) ||
        file_exists(public_path('hot'))
    )
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
</head>

<body class="min-h-screen bg-[#f5f9f6] font-sans text-[#102f3a]">

    @php
        $authRoutesReady =
            Route::has('login') &&
            Route::has('register') &&
            Route::has('dashboard') &&
            Route::has('logout');
    @endphp

    <!-- Development notice -->
    <div class="bg-[#0c2b37] px-4 py-2 text-center text-xs text-white">
        <span class="font-semibold text-amber-300">
            PREVIEW
        </span>

        <span class="text-slate-200">
            — This platform is under development.
            Please do not submit real reports or personal documents.
        </span>
    </div>

    <!-- Main navigation -->
    <header class="relative z-30 border-b border-slate-200 bg-white">

        <div class="mx-auto flex max-w-7xl items-center
                    justify-between gap-4 px-5 py-5">

            <!-- Logo and project name -->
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

                <!-- Brand text -->
                <div class="min-w-0">
                    <div class="text-lg font-extrabold tracking-tight">
                        Truth Uncovered
                    </div>

                    <div class="text-[10px] font-semibold uppercase
                                tracking-[0.17em] text-slate-500">
                        A safer way to speak up
                    </div>
                </div>

                <!-- Bangladesh flag -->
                <x-bd-flag class="ml-1 hidden h-5 w-8 sm:block"/>

            </a>

            <!-- Desktop navigation -->
            <nav
                class="hidden items-center gap-6 text-sm font-semibold
                       text-slate-600 lg:flex"
                aria-label="Main navigation"
            >

                <a
                    href="{{ route('home') }}"
                    class="{{ request()->routeIs('home') ? 'text-[#07655d]' : 'hover:text-[#07655d]' }}"
                >
                    Home
                </a>

                <a
                    href="{{ route('home') }}#how-it-works"
                    class="hover:text-[#07655d]"
                >
                    How it works
                </a>

                <a
                    href="{{ route('home') }}#privacy"
                    class="hover:text-[#07655d]"
                >
                    Privacy
                </a>

                <a
                    href="{{ route('home') }}#public-directory"
                    class="hover:text-[#07655d]"
                >
                    Public reports
                </a>

            </nav>

            <!-- Desktop authentication buttons -->
            <div class="hidden items-center gap-3 lg:flex">

                @if ($authRoutesReady)

                    @guest

                        <!-- Login -->
                        <a
                            href="{{ route('login') }}"
                            class="rounded-xl px-4 py-3 text-sm
                                   font-bold text-[#07655d]
                                   transition hover:bg-slate-100"
                        >
                            Login
                        </a>

                        <!-- Sign Up -->
                        <a
                            href="{{ route('register') }}"
                            class="rounded-xl bg-[#07655d] px-5 py-3
                                   text-sm font-bold text-white
                                   transition hover:bg-[#054f49]"
                        >
                            Sign Up
                        </a>

                    @else

                        <!-- Dashboard -->
                        <a
                            href="{{ route('dashboard') }}"
                            class="rounded-xl px-4 py-3 text-sm
                                   font-bold text-[#07655d]
                                   transition hover:bg-slate-100"
                        >
                            Dashboard
                        </a>

                        <!-- Logout -->
                        <form
                            method="POST"
                            action="{{ route('logout') }}"
                        >
                            @csrf

                            <button
                                type="submit"
                                class="rounded-xl bg-[#07655d]
                                       px-5 py-3 text-sm font-bold
                                       text-white transition
                                       hover:bg-[#054f49]"
                            >
                                Logout
                            </button>
                        </form>

                    @endguest

                @else

                    <!-- Shown until authentication routes are ready -->
                    <a
                        href="{{ route('home') }}#how-it-works"
                        class="rounded-xl bg-[#07655d]
                               px-5 py-3 text-sm font-bold
                               text-white hover:bg-[#054f49]"
                    >
                        Get started
                    </a>

                @endif

            </div>

            <!-- Mobile navigation -->
            <details class="relative lg:hidden">

                <summary
                    class="cursor-pointer list-none rounded-lg
                           border border-slate-200 px-4 py-2
                           text-sm font-semibold
                           hover:bg-slate-50"
                >
                    Menu
                </summary>

                <nav
                    class="absolute right-0 z-40 mt-3 flex w-64
                           flex-col gap-4 rounded-xl border
                           border-slate-200 bg-white p-5
                           text-sm shadow-xl"
                    aria-label="Mobile navigation"
                >

                    <a
                        href="{{ route('home') }}"
                        class="font-semibold hover:text-[#07655d]"
                    >
                        Home
                    </a>

                    <a
                        href="{{ route('home') }}#how-it-works"
                        class="font-semibold hover:text-[#07655d]"
                    >
                        How it works
                    </a>

                    <a
                        href="{{ route('home') }}#privacy"
                        class="font-semibold hover:text-[#07655d]"
                    >
                        Privacy
                    </a>

                    <a
                        href="{{ route('home') }}#public-directory"
                        class="font-semibold hover:text-[#07655d]"
                    >
                        Public reports
                    </a>

                    <div class="border-t border-slate-200"></div>

                    <!-- Mobile authentication -->
                    @if ($authRoutesReady)

                        @guest

                            <a
                                href="{{ route('login') }}"
                                class="font-bold text-[#07655d]"
                            >
                                Login
                            </a>

                            <a
                                href="{{ route('register') }}"
                                class="rounded-xl bg-[#07655d]
                                       px-4 py-3 text-center
                                       font-bold text-white"
                            >
                                Sign Up
                            </a>

                        @else

                            <a
                                href="{{ route('dashboard') }}"
                                class="font-bold text-[#07655d]"
                            >
                                Dashboard
                            </a>

                            <form
                                method="POST"
                                action="{{ route('logout') }}"
                            >
                                @csrf

                                <button
                                    type="submit"
                                    class="w-full rounded-xl
                                           bg-[#07655d] px-4 py-3
                                           text-center font-bold
                                           text-white"
                                >
                                    Logout
                                </button>
                            </form>

                        @endguest

                    @else

                        <a
                            href="{{ route('home') }}#how-it-works"
                            class="rounded-xl bg-[#07655d]
                                   px-4 py-3 text-center
                                   font-bold text-white"
                        >
                            Get started
                        </a>

                    @endif

                </nav>

            </details>

        </div>
    </header>

    <!-- Main page content -->
    <main id="main-content">
        @yield('content')
    </main>

    <!-- Shared footer -->
    <footer class="border-t border-slate-200 bg-white">

        <div class="mx-auto flex max-w-7xl flex-col
                    gap-6 px-5 py-10
                    md:flex-row md:items-center
                    md:justify-between">

            <!-- Footer brand -->
            <div class="space-y-2">

                <div class="flex items-center gap-3">

                    <x-bd-flag class="h-5 w-8"/>

                    <p class="font-extrabold text-[#07655d]">
                        Truth Uncovered
                    </p>

                </div>

                <p class="text-sm text-slate-500">
                    A privacy-focused civic reporting project
                    for Bangladesh.
                </p>

                <p class="text-xs text-slate-400">
                    CSE471 — System Analysis and Design
                </p>

            </div>

            <!-- Footer information -->
            <div class="max-w-md">

                <p class="text-xs leading-6 text-slate-500">
                    University project prototype.
                    Sample records are fictional and do not
                    represent verified real-world incidents
                    or allegations.
                </p>

                <p class="mt-3 text-xs text-slate-400">
                    &copy; {{ date('Y') }} Truth Uncovered.
                    All rights reserved.
                </p>

            </div>

        </div>

    </footer>

</body>
</html>
