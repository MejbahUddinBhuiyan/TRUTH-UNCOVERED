<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', __('admin.common.panel_title').' — Truth Uncovered')</title>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
    <link rel="stylesheet" href="{{ asset('notifications.css') }}">
</head>
<body class="admin-workspace min-h-screen bg-[#f5f8f7] font-sans text-[#102f3a]" data-submitting-label="{{ __('admin.common.saving') }}">
<a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-xl focus:bg-white focus:p-4 focus:font-bold">{{ __('admin.common.skip') }}</a>
<div class="min-h-screen">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-[1600px] flex-wrap items-center justify-between gap-4 px-4 py-4 sm:px-6 lg:px-8">
            <div class="flex min-w-0 items-center gap-3">
                @include('partials.corner-back-arrow', ['fallback' => route('admin.dashboard')])
                <a href="{{ route('admin.dashboard') }}" class="flex min-w-0 items-center gap-3">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-[#07655d] text-xl font-bold text-white">TU</span>
                    <span><span class="block text-lg font-extrabold">Truth Uncovered</span><span class="block text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('admin.common.workspace') }}</span></span>
                </a>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <form method="POST" action="{{ route('language.update') }}" class="flex rounded-xl border border-slate-200 p-1" aria-label="{{ __('admin.common.language') }}">
                    @csrf
                    @foreach (['en' => 'EN', 'bn' => 'বাংলা'] as $locale => $label)
                        <button type="submit" name="locale" value="{{ $locale }}" aria-pressed="{{ app()->getLocale() === $locale ? 'true' : 'false' }}" class="rounded-lg px-3 py-2 text-sm font-bold {{ app()->getLocale() === $locale ? 'bg-[#07655d] text-white' : 'text-slate-600' }}">{{ $label }}</button>
                    @endforeach
                </form>
                <div class="hidden min-w-0 border-l border-slate-200 pl-4 sm:block"><p class="text-sm font-bold">{{ auth()->user()->name }}</p><p class="text-xs text-slate-500">{{ __('admin.common.administrator') }}</p></div>
                <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold hover:bg-slate-100">{{ __('admin.common.logout') }}</button></form>
            </div>
        </div>
    </header>

    <div class="mx-auto flex max-w-[1600px] flex-col gap-6 px-4 py-6 sm:px-6 lg:flex-row lg:gap-8 lg:px-8">
        <aside class="w-full shrink-0 lg:w-64">
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm lg:sticky lg:top-6">
                <p class="mb-4 px-3 text-xs font-bold uppercase tracking-widest text-slate-500">{{ __('admin.common.management') }}</p>
                <nav class="grid grid-cols-2 gap-1 lg:block lg:space-y-1" aria-label="{{ __('admin.common.management') }}">
                    @foreach ([
                        ['admin.dashboard', 'admin.dashboard', 'admin.nav.dashboard'],
                        ['admin.reports.index', 'admin.reports.*', 'admin.nav.verification'],
                        ['admin.civic-contributions.index', 'admin.civic-contributions.*', 'admin.nav.civic_rewards'],
                        ['admin.moderation.dashboard', 'admin.moderation.*', 'admin.nav.moderation'],
                        ['admin.evidence.index', 'admin.evidence.*', 'admin.evidence.title'],
                        ['admin.publication.index', 'admin.publication.*', 'admin.publication.title'],
                        ['admin.citizen-verification.index', 'admin.citizen-verification.*', 'verification.admin.nav'],
                        ['admin.organizations.index', 'admin.organizations.*', 'multi_admin.nav.organizations'],
                        ['admin.email-notifications.index', 'admin.email-notifications.*', 'multi_admin.nav.emails'],
                        ['admin.impact-stories.index', 'admin.impact-stories.*', 'impact.nav'],
                        ['admin.legal-awareness.articles.index', 'admin.legal-awareness.*', 'legal.admin.nav'],
                        ['duplicates.index', 'duplicates.*', 'duplicates.nav'],
                        ['admin.audit.index', 'admin.audit.*', 'admin.audit.title'],
                    ] as [$destination, $pattern, $label])
                        <a href="{{ route($destination) }}" @if (request()->routeIs($pattern)) aria-current="page" @endif class="block min-w-0 rounded-xl px-4 py-3 text-sm font-semibold {{ request()->routeIs($pattern) ? 'bg-[#07655d] text-white' : 'text-slate-700 hover:bg-slate-100' }}">{{ __($label) }}</a>
                    @endforeach
                    @can('manage-trust')<a href="{{ route('trust.admin.index') }}" class="block min-w-0 rounded-xl px-4 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-100">{{ __('admin.nav.trust') }}</a>@endcan
                </nav>
                <div class="my-5 border-t border-slate-200"></div>
                <p class="mb-2 px-3 text-xs font-bold uppercase tracking-widest text-slate-500">{{ __('admin.common.quick_links') }}</p>
                <nav class="grid grid-cols-2 gap-1 lg:block lg:space-y-1" aria-label="{{ __('admin.common.quick_links') }}">
                    <a href="{{ route('public-reports.index') }}" class="block rounded-xl px-4 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-100">{{ __('admin.nav.public') }}</a>
                    <a href="{{ route('home') }}" class="block rounded-xl px-4 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-100">{{ __('admin.nav.home') }}</a>
                </nav>
            </div>
        </aside>
        <main id="main-content" tabindex="-1" class="min-w-0 flex-1 pb-12">@yield('content')</main>
    </div>
    <footer class="border-t border-slate-200 bg-white"><div class="mx-auto flex max-w-[1600px] flex-wrap items-center justify-between gap-3 px-6 py-5 text-xs text-slate-500"><span>&copy; {{ date('Y') }} Truth Uncovered</span><span>{{ __('admin.common.footer') }}</span></div></footer>
</div>
    @include('partials.toast-flash')
    @include('cases._messages')
</body>
</html>
