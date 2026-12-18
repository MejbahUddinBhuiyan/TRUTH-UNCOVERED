<nav aria-label="{{ __('multi_admin.sections.nav') }}" class="rounded-2xl border border-slate-200 bg-white p-3 shadow-sm">
    <ul class="flex flex-wrap gap-2 text-sm font-semibold">
        @foreach (['verification-decision' => 'case_review', 'evidence-requests' => 'evidence_requests', 'organization-assignment' => 'assignment', 'documented-outcome' => 'outcome', 'review-decisions' => 'decisions', 'audit-history' => 'audit'] as $anchor => $label)
            <li><a href="#{{ $anchor }}" class="inline-flex min-h-11 items-center rounded-lg px-3 py-2 text-[#07655d] hover:bg-[#eff7f2] focus:outline-none focus:ring-2 focus:ring-[#07655d]">{{ __('multi_admin.sections.'.$label) }}</a></li>
        @endforeach
    </ul>
</nav>
