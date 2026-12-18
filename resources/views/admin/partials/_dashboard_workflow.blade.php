<section aria-labelledby="workflow-statistics-heading" data-workflow-stats>
    <h2 id="workflow-statistics-heading" class="mb-4 text-xl font-extrabold">{{ __('multi_admin.dashboard.heading') }}</h2>
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        @foreach ($workflowStats as [$key, $count, $url])
            <a href="{{ $url }}" class="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm hover:border-[#07655d]" data-workflow-stat="{{ $key }}">
                <p class="min-h-10 text-sm font-medium leading-5 text-slate-600">{{ __('multi_admin.dashboard.'.$key) }}</p>
                <p class="mt-3 text-3xl font-extrabold text-[#07655d]">{{ number_format($count) }}</p>
            </a>
        @endforeach
    </div>
</section>
