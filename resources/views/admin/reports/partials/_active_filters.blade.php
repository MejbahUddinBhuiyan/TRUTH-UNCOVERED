@php
    $labels = ['search' => 'admin.queue.search', 'status' => 'admin.queue.status', 'category' => 'admin.queue.category', 'division' => 'admin.queue.division',
        'reference' => 'multi_admin.filters.reference', 'title' => 'multi_admin.filters.title', 'district' => 'multi_admin.filters.district',
        'organization' => 'multi_admin.filters.organization', 'assignment' => 'multi_admin.filters.assignment', 'evidence_request' => 'multi_admin.filters.evidence_request',
        'date_from' => 'multi_admin.filters.date_from', 'date_to' => 'multi_admin.filters.date_to'];
    $active = collect($filters)->only(array_keys($labels))->filter(fn ($value) => filled($value));
    $display = function (string $key, string $value) use ($organizations) {
        return match ($key) {
            'status' => \App\Enums\ReportStatus::tryFrom($value)?->label() ?? $value,
            'category' => \App\Enums\ReportCategory::tryFrom($value)?->label() ?? $value,
            'organization' => collect($organizations ?? [])->firstWhere('uuid', $value)?->displayName() ?? $value,
            'assignment' => __('multi_admin.filters.assignment_options.'.$value),
            'evidence_request' => __('multi_admin.filters.evidence_options.'.$value),
            default => $value,
        };
    };
@endphp
@if ($active->isNotEmpty())
    <div class="flex flex-wrap items-center gap-2" aria-label="{{ __('multi_admin.filters.selected') }}" data-active-filters>
        <span class="text-sm font-semibold text-slate-600">{{ __('multi_admin.filters.selected') }}:</span>
        @foreach ($active as $key => $value)
            <a href="{{ route('admin.reports.index', array_merge(request()->except(['page', $key]))) }}" class="inline-flex min-h-9 items-center gap-1 rounded-full border border-teal-200 bg-[#eff7f2] px-3 py-1 text-xs font-semibold text-[#07655d] hover:bg-teal-100">
                {{ __($labels[$key]) }}: {{ $display($key, (string) $value) }} <span aria-hidden="true">&times;</span><span class="sr-only">{{ __('multi_admin.filters.remove') }}</span>
            </a>
        @endforeach
    </div>
@endif
