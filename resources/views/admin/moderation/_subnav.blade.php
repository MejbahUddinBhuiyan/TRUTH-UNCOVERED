<nav aria-label="{{ __('moderation.title') }}" class="flex flex-wrap gap-2 border-b border-slate-200 pb-4">
    <a
        href="{{ route('admin.moderation.dashboard') }}"
        class="rounded-xl px-4 py-2 text-sm font-bold transition {{ request()->routeIs('admin.moderation.dashboard') ? 'bg-[#07655d] text-white' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}"
    >
        {{ __('moderation.admin.nav.overview') }}
    </a>
    <a
        href="{{ route('admin.moderation.queue') }}"
        class="rounded-xl px-4 py-2 text-sm font-bold transition {{ request()->routeIs('admin.moderation.queue', 'admin.moderation.cases.*') ? 'bg-[#07655d] text-white' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}"
    >
        {{ __('moderation.admin.nav.queue') }}
    </a>
    <a
        href="{{ route('admin.moderation.offenders.index') }}"
        class="rounded-xl px-4 py-2 text-sm font-bold transition {{ request()->routeIs('admin.moderation.offenders.*') ? 'bg-[#07655d] text-white' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}"
    >
        {{ __('moderation.admin.nav.offenders') }}
    </a>
</nav>
