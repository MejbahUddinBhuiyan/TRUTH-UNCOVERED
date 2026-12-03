<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>@yield('title', 'Truth Uncovered')</title>

    <meta name="description"
          content="Truth Uncovered — a privacy-focused civic reporting platform for Bangladesh.">

    @if (
        file_exists(public_path('build/manifest.json')) ||
        file_exists(public_path('hot'))
    )
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
</head>

<body class="min-h-screen bg-[#f5f9f6] font-sans text-[#102f3a]">

    <!-- Development notice -->
    <div class="bg-[#0c2b37] px-4 py-2 text-center text-xs text-white">
        <span class="font-semibold text-amber-300">
            PREVIEW
        </span>
        <span class="text-slate-200">
           — This platform is under development. Please do not submit real reports or personal documents.
        </span>
    </div>

    <!-- Main navigation -->
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-7xl items-center justify-between gap-5 px-5 py-5">

            <a href="{{ route('home') }}"
               class="flex items-center gap-3">
                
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


                <div>
                    <div class="text-lg font-extrabold tracking-tight">
                        Truth Uncovered
                    </div>
                    <div class="text-[10px] font-semibold uppercase
                                tracking-[0.17em] text-slate-500">
                        A safer way to speak up
                    </div>

                    <x-bd-flag class="ml-1 h-5 w-8"/>

                </div>
            </a>

            <nav class="hidden items-center gap-7 text-sm font-semibold
                        text-slate-600 lg:flex"
                 aria-label="Main navigation">
                <a href="{{ route('home') }}"
                   class="text-[#07655d] hover:text-[#044b45]">
                    Home
                </a>

                <a href="{{ route('home') }}#how-it-works"
                   class="hover:text-[#07655d]">
                    How it works
                </a>

                <a href="{{ route('home') }}#privacy"
                   class="hover:text-[#07655d]">
                    Privacy
                </a>

                <a href="{{ route('home') }}#public-directory"
                   class="hover:text-[#07655d]">
                    Public reports
                </a>
            </nav>

            <a href="{{ route('home') }}#how-it-works"
               class="hidden rounded-xl bg-[#07655d] px-5 py-3
                      text-sm font-bold text-white hover:bg-[#054f49]
                      lg:inline-flex">
                Get started
            </a>

            <!-- Mobile navigation -->
            <details class="relative lg:hidden">
                <summary class="cursor-pointer rounded-lg border
                                border-slate-200 px-4 py-2 text-sm
                                font-semibold">
                    Menu
                </summary>

                <nav class="absolute right-0 z-20 mt-2 flex w-56
                            flex-col gap-4 rounded-xl border
                            border-slate-200 bg-white p-5 shadow-xl"
                     aria-label="Mobile navigation">
                    <a href="{{ route('home') }}">Home</a>
                    <a href="{{ route('home') }}#how-it-works">
                        How it works
                    </a>
                    <a href="{{ route('home') }}#privacy">
                        Privacy
                    </a>
                    <a href="{{ route('home') }}#public-directory">
                        Public reports
                    </a>
                </nav>
            </details>
        </div>
    </header>

    <main>
        @yield('content')
    </main>

    <!-- Shared footer -->
    <footer class="border-t border-slate-200 bg-white">
        <div class="mx-auto flex max-w-7xl flex-col gap-5
                    px-5 py-9 md:flex-row md:items-center
                    md:justify-between">
            <div>
                <p class="font-extrabold text-[#07655d]">
                    Truth Uncovered
                </p>
                <p class="mt-1 text-sm text-slate-500">
                    A privacy-focused civic reporting project.
                </p>
            </div>

            <p class="max-w-md text-xs leading-6 text-slate-500">
                University project prototype. Demonstration data is
                fictional and does not represent verified real-world
                incidents or allegations.
            </p>
        </div>
    </footer>
</body>
</html>
