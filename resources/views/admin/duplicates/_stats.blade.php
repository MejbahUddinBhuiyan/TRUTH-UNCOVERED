{{-- Expects $stats --}}
<div class="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-7">
    @foreach (['analyzed', 'pending_analysis', 'pairs', 'pending_review', 'confirmed', 'dismissed', 'failed'] as $key)
        <div class="rounded-2xl border border-slate-200 bg-white p-4">
            <div class="text-xs font-semibold text-slate-500">{{ __('duplicates.stats.'.$key) }}</div>
            <div class="mt-1 text-2xl font-extrabold text-[#07655d]">{{ number_format($stats[$key]) }}</div>
        </div>
    @endforeach
</div>
