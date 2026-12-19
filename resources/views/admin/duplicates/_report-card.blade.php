{{-- Expects $report, $heading, $evidence (int|null). All values are escaped by {{ }}. --}}
<div class="rounded-2xl border border-slate-200 bg-white p-5">
    <h2 class="text-sm font-extrabold uppercase tracking-wide text-[#07655d]">{{ $heading }}</h2>

    @if ($report === null)
        <p class="mt-3 text-sm text-slate-500">{{ __('duplicates.list.unknown') }}</p>
    @else
        <dl class="mt-3 space-y-3 text-sm">
            <div>
                <dt class="font-bold text-slate-500">{{ __('duplicates.compare.reference') }}</dt>
                <dd>{{ $report->reference ?? __('duplicates.list.no_reference') }}</dd>
            </div>
            <div>
                <dt class="font-bold text-slate-500">{{ __('duplicates.compare.title') }}</dt>
                <dd class="font-semibold">{{ $report->title }}</dd>
            </div>
            <div>
                <dt class="font-bold text-slate-500">{{ __('duplicates.compare.description') }}</dt>
                <dd class="whitespace-pre-line break-words">{{ $report->description }}</dd>
            </div>
            <div>
                <dt class="font-bold text-slate-500">{{ __('duplicates.compare.category') }}</dt>
                <dd>{{ $report->category?->label() ?? __('duplicates.list.unknown') }}</dd>
            </div>
            <div>
                <dt class="font-bold text-slate-500">{{ __('duplicates.compare.incident_datetime') }}</dt>
                <dd>{{ $report->incident_date?->format('Y-m-d') ?? __('duplicates.list.unknown') }} {{ $report->incident_time }}</dd>
            </div>
            <div>
                <dt class="font-bold text-slate-500">{{ __('duplicates.compare.division') }}</dt>
                <dd>{{ $report->division ?? __('duplicates.list.unknown') }}</dd>
            </div>
            <div>
                <dt class="font-bold text-slate-500">{{ __('duplicates.compare.district') }}</dt>
                <dd>{{ $report->district ?? __('duplicates.list.unknown') }}</dd>
            </div>
            <div>
                <dt class="font-bold text-slate-500">{{ __('duplicates.compare.area') }}</dt>
                <dd class="break-words">{{ $report->upazila_or_location ?? __('duplicates.list.unknown') }}</dd>
            </div>
            <div>
                <dt class="font-bold text-slate-500">{{ __('duplicates.compare.institution') }}</dt>
                <dd class="break-words">{{ $report->institution_name ?? __('duplicates.list.unknown') }}</dd>
            </div>
            <div>
                <dt class="font-bold text-slate-500">{{ __('duplicates.compare.report_status') }}</dt>
                <dd>{{ $report->status?->label() }}</dd>
            </div>
            <div>
                <dt class="font-bold text-slate-500">{{ __('duplicates.compare.evidence') }}</dt>
                <dd>{{ $evidence === null ? __('duplicates.compare.evidence_unknown') : $evidence }}</dd>
            </div>
        </dl>

        @if (\Illuminate\Support\Facades\Route::has('admin.reports.show'))
            <a href="{{ route('admin.reports.show', $report) }}" class="mt-4 inline-block text-sm font-bold text-[#07655d] underline">
                {{ __('duplicates.compare.open_report') }}
            </a>
        @endif
    @endif
</div>
