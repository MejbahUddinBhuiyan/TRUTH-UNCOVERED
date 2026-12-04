{{-- Secondary navigation for the Trust Score section --}}
@php
    $links = [
        'trust.dashboard' => __('trust.nav'),
        'trust.institutions.index' => __('trust.dashboard.browse'),
        'trust.compare' => __('trust.dashboard.compare'),
        'trust.methodology' => __('trust.dashboard.methodology'),
    ];
@endphp

<nav class="border-b border-slate-200 bg-white" aria-label="{{ __('trust.nav') }}">
    <div class="mx-auto flex max-w-7xl gap-1 overflow-x-auto px-5 text-sm font-semibold">
        @foreach ($links as $route => $label)
            <a href="{{ route($route) }}"
               @class([
                   'whitespace-nowrap border-b-2 px-3 py-4',
                   'border-[#07655d] text-[#07655d]' => request()->routeIs($route),
                   'border-transparent text-slate-600 hover:text-[#07655d]' => ! request()->routeIs($route),
               ])>
                {{ $label }}
            </a>
        @endforeach

        @can('manage-trust')
            <a href="{{ route('trust.admin.index') }}"
               class="ml-auto whitespace-nowrap border-b-2 border-transparent px-3 py-4 text-amber-700 hover:text-amber-900">
                {{ __('trust.nav_admin') }}
            </a>
        @endcan
    </div>
</nav>
