<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CaseOutcome;
use App\Models\Report;
use App\Services\ImpactStories\CaseOutcomeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CaseOutcomeController extends Controller
{
    public function store(Request $request, Report $report, CaseOutcomeService $service): RedirectResponse
    {
        abort_if($report->isDraft(), 404);
        $data = $request->validate([
            'outcome_type' => ['required', Rule::in(CaseOutcome::TYPES)],
            'outcome_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'internal_explanation' => ['required', 'string', 'min:10', 'max:3000'],
            'supporting_reference' => ['nullable', 'string', 'max:190'],
            'public_summary_en' => ['required', 'string', 'min:20', 'max:1000'],
            'public_summary_bn' => ['nullable', 'string', 'max:1000'],
            'outcome_version' => ['nullable', 'integer', 'min:1'],
        ]);
        $service->record($report, $request->user(), $data, isset($data['outcome_version']) ? (int) $data['outcome_version'] : null);

        return redirect()->to(route('admin.reports.show', $report).'#documented-outcome')
            ->with('success', __('impact.outcomes.saved'))->with('workflow_section', 'documented-outcome');
    }

    public function verify(Request $request, Report $report, CaseOutcomeService $service): RedirectResponse
    {
        $outcome = CaseOutcome::query()->where('report_id', $report->getKey())->firstOrFail();
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'verification_note' => ['nullable', 'string', 'max:1000'],
            'outcome_version' => ['required', 'integer', 'min:1'],
        ]);
        $service->verify($outcome, $request->user(), $data['decision'] === 'approve', $data['verification_note'] ?? null, (int) $data['outcome_version']);

        return redirect()->to(route('admin.reports.show', $report).'#documented-outcome')
            ->with('success', __($data['decision'] === 'approve' ? 'impact.outcomes.approved' : 'impact.outcomes.rejected'))
            ->with('workflow_section', 'documented-outcome');
    }
}
