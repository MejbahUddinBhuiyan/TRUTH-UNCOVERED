@if ($report->relationLoaded('activeAssignment') && $report->activeAssignment)
    <span class="mt-2 block text-xs font-semibold text-sky-800" data-queue-assignment>{{ __('multi_admin.filters.assigned_to', ['name' => $report->activeAssignment->organization?->displayName()]) }}</span>
@endif
@if (($report->open_evidence_requests_count ?? 0) > 0)
    <span class="mt-1 inline-block rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-xs font-bold text-amber-900" data-queue-evidence-request>{{ __('multi_admin.filters.open_request') }}</span>
@endif
