{{-- Section header + tabs. Expects $active ('suggestions' | 'status'). --}}
<section class="bg-gradient-to-br from-[#f1f8f4] to-[#e3f0e9] py-10">
    <div class="mx-auto max-w-7xl px-5">
        <p class="text-sm font-bold uppercase tracking-widest text-[#07655d]">{{ __('duplicates.nav') }}</p>
        <h1 class="mt-2 text-3xl font-extrabold text-[#102f3a]">{{ __('duplicates.heading') }}</h1>
        <p class="mt-2 text-slate-600">{{ __('duplicates.subtitle') }}</p>

        <nav class="mt-6 flex flex-wrap gap-2" aria-label="{{ __('duplicates.nav') }}">
            <a href="{{ route('duplicates.index') }}"
               @if ($active === 'suggestions') aria-current="page" @endif
               class="rounded-xl border px-4 py-2 text-sm font-bold {{ $active === 'suggestions' ? 'border-[#07655d] bg-[#07655d] text-white' : 'border-slate-300 bg-white text-slate-700 hover:border-[#07655d]' }}">
                {{ __('duplicates.tabs.suggestions') }}
            </a>
            <a href="{{ route('duplicates.status') }}"
               @if ($active === 'status') aria-current="page" @endif
               class="rounded-xl border px-4 py-2 text-sm font-bold {{ $active === 'status' ? 'border-[#07655d] bg-[#07655d] text-white' : 'border-slate-300 bg-white text-slate-700 hover:border-[#07655d]' }}">
                {{ __('duplicates.tabs.status') }}
            </a>
        </nav>
    </div>
</section>
