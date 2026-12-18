<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Models\ReportEvidenceRequest;
use App\Services\MultiAdmin\EvidenceRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Citizen response to an administrator's evidence request. */
class EvidenceRequestResponseController extends Controller
{
    public function respond(Request $request, Report $report, ReportEvidenceRequest $evidenceRequest, EvidenceRequestService $service): RedirectResponse
    {
        Gate::authorize('viewCase', $report);
        abort_unless($evidenceRequest->report_id === $report->getKey(), 404);

        $data = $request->validate([
            'response_text' => ['nullable', 'string', 'max:2000'],
            'version' => ['required', 'integer', 'min:1'],
        ], ['version.*' => __('multi_admin.validation.response_stale')]);

        $service->respond($evidenceRequest, $request->user(), $data['response_text'] ?? null, (int) $data['version']);

        return redirect()->to(route('reports.case', $report).'#evidence-requests')
            ->with('status', __('multi_admin.citizen.response_saved'));
    }
}
