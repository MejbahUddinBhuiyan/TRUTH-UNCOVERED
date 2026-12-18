<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Report;
use App\Models\ReportEvidenceRequest;
use App\Models\ReportOrganizationAssignment;
use App\Services\MultiAdmin\EvidenceRequestService;
use App\Services\MultiAdmin\OrganizationAssignmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Evidence requests and organization assignments on the admin report page. */
class ReportWorkflowController extends Controller
{
    private const REVISION = ['required', 'string', 'regex:/^[a-f0-9]{64}$/'];

    public function storeEvidenceRequest(Request $request, Report $report, EvidenceRequestService $service): RedirectResponse
    {
        abort_if($report->isDraft(), 404);
        $data = $request->validate([
            'title' => ['required', 'string', 'min:5', 'max:160'],
            'instructions' => ['required', 'string', 'min:10', 'max:2000'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
            'due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today', 'before:+1 year'],
            'review_revision' => self::REVISION,
        ], $this->messages());

        $service->create($report, $request->user(), $data['title'], $data['instructions'], $data['internal_note'] ?? null, $data['due_date'] ?? null, $data['review_revision']);

        return $this->back($report, 'evidence-requests', __('multi_admin.requests.created'));
    }

    public function cancelEvidenceRequest(Request $request, Report $report, ReportEvidenceRequest $evidenceRequest, EvidenceRequestService $service): RedirectResponse
    {
        abort_unless($evidenceRequest->report_id === $report->getKey(), 404);
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'version' => ['required', 'integer', 'min:1'],
        ], $this->messages());
        $service->cancel($evidenceRequest, $request->user(), $data['reason'], (int) $data['version']);

        return $this->back($report, 'evidence-requests', __('multi_admin.requests.cancelled'));
    }

    public function assign(Request $request, Report $report, OrganizationAssignmentService $service): RedirectResponse
    {
        abort_if($report->isDraft(), 404);
        $data = $this->assignmentData($request);
        $service->assign($report, $request->user(), $this->organization($data['organization']), $data['reason'], $data['instructions'] ?? null, $data['public_note'] ?? null, $data['assignment_revision']);

        return $this->back($report, 'organization-assignment', __('multi_admin.assignments.assigned'));
    }

    public function reassign(Request $request, Report $report, ReportOrganizationAssignment $assignment, OrganizationAssignmentService $service): RedirectResponse
    {
        abort_unless($assignment->report_id === $report->getKey(), 404);
        $data = $this->assignmentData($request);
        $service->reassign($assignment, $request->user(), $this->organization($data['organization']), $data['reason'], $data['instructions'] ?? null, $data['public_note'] ?? null, $data['assignment_revision']);

        return $this->back($report, 'organization-assignment', __('multi_admin.assignments.reassigned'));
    }

    public function cancelAssignment(Request $request, Report $report, ReportOrganizationAssignment $assignment, OrganizationAssignmentService $service): RedirectResponse
    {
        abort_unless($assignment->report_id === $report->getKey(), 404);
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
            'assignment_revision' => self::REVISION,
        ], $this->messages());
        $service->cancel($assignment, $request->user(), $data['reason'], $data['assignment_revision']);

        return $this->back($report, 'organization-assignment', __('multi_admin.assignments.cancelled'));
    }

    public function progress(Request $request, Report $report, ReportOrganizationAssignment $assignment, OrganizationAssignmentService $service): RedirectResponse
    {
        abort_unless($assignment->report_id === $report->getKey(), 404);
        $data = $request->validate([
            'progress_status' => ['required', Rule::in([ReportOrganizationAssignment::IN_PROGRESS, ReportOrganizationAssignment::COMPLETED])],
            'note' => ['required', 'string', 'min:10', 'max:2000'],
            'visible_to_citizen' => ['nullable', 'boolean'],
            'assignment_revision' => self::REVISION,
        ], $this->messages());
        $service->recordProgress($assignment, $request->user(), $data['progress_status'], $data['note'], $request->boolean('visible_to_citizen'), $data['assignment_revision']);

        return $this->back($report, 'organization-assignment', __('multi_admin.assignments.progress_saved'));
    }

    /** @return array<string, mixed> */
    private function assignmentData(Request $request): array
    {
        return $request->validate([
            'organization' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
            'instructions' => ['nullable', 'string', 'max:2000'],
            'public_note' => ['nullable', 'string', 'max:500'],
            'assignment_revision' => self::REVISION,
        ], $this->messages());
    }

    private function organization(string $uuid): Organization
    {
        $organization = Organization::query()->where('uuid', $uuid)->first();
        if ($organization === null) {
            throw ValidationException::withMessages(['organization' => __('multi_admin.validation.organization_inactive')]);
        }

        return $organization;
    }

    private function back(Report $report, string $anchor, string $message): RedirectResponse
    {
        return redirect()->to(route('admin.reports.show', $report).'#'.$anchor)->with('success', $message)->with('workflow_section', $anchor);
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'review_revision.*' => __('multi_admin.stale'),
            'assignment_revision.*' => __('multi_admin.stale'),
            'version.*' => __('multi_admin.stale'),
        ];
    }
}
