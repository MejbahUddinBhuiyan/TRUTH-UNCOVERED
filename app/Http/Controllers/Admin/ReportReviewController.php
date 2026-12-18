<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Report;
use App\Models\ReportEvidenceRequest;
use App\Models\ReportReviewDecision;
use App\Services\AdminReportLifecycleService;
use App\Services\AdminReportVerificationService;
use App\Services\Reports\CaseTrackingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ReportReviewController extends Controller
{
    public function tracking(Request $request, Report $report, CaseTrackingService $tracking): JsonResponse
    {
        return response()->json(['data' => $tracking->project($report, $request->user())])
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * Display the administrator's report verification queue.
     */
    public function index(Request $request): View
    {
        $sortOptions = [
            'newest' => ['submitted_at', 'desc'],
            'oldest' => ['submitted_at', 'asc'],
            'updated' => ['updated_at', 'desc'],
            'incident_newest' => ['incident_date', 'desc'],
            'incident_oldest' => ['incident_date', 'asc'],
            'reference' => ['reference', 'asc'],
            'status' => ['status', 'asc'],
            'category' => ['category', 'asc'],
            'division' => ['division', 'asc'],
        ];

        // Never expose private drafts in the admin queue.
        $statuses = array_values(array_filter(
            ReportStatus::cases(),
            fn (ReportStatus $status): bool => $status !== ReportStatus::Draft
        ));

        $categories = ReportCategory::cases();

        $validated = $request->validate([
            'search' => [
                'nullable',
                'string',
                'max:150',
            ],

            'status' => [
                'nullable',
                Rule::in(array_map(
                    fn (ReportStatus $status): string => $status->value,
                    $statuses
                )),
            ],

            'category' => [
                'nullable',
                Rule::in(array_map(
                    fn (ReportCategory $category): string => $category->value,
                    $categories
                )),
            ],

            'division' => [
                'nullable',
                'string',
                'max:100',
            ],

            'sort' => [
                'nullable',
                Rule::in(array_keys($sortOptions)),
            ],

            // Extended filters (Multi-Admin Verification).
            'reference' => ['nullable', 'string', 'max:40'],
            'title' => ['nullable', 'string', 'max:150'],
            'district' => ['nullable', 'string', 'max:100'],
            'organization' => ['nullable', 'uuid'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'evidence_request' => ['nullable', Rule::in(['pending', 'responded', 'any_open', 'none'])],
            'assignment' => ['nullable', Rule::in(['active', 'unassigned'])],
        ]);

        $sort = $validated['sort'] ?? 'newest';

        [$sortColumn, $sortDirection] = $sortOptions[$sort];

        // Search, filter, sort and paginate submitted reports.
        $reports = Report::query()
            ->where('status', '!=', ReportStatus::Draft->value)
            ->filter([
                'search' => $validated['search'] ?? null,
                'status' => $validated['status'] ?? null,
                'category' => $validated['category'] ?? null,
                'division' => $validated['division'] ?? null,
            ])
            ->adminQueueFilter($validated)
            ->with(['activeAssignment.organization:id,uuid,name,name_bn'])
            ->withCount(['evidenceRequests as open_evidence_requests_count' => fn ($q) => $q->whereIn('status', ReportEvidenceRequest::OPEN_STATUSES)])
            ->orderBy($sortColumn, $sortDirection)
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        // Available divisions from non-draft reports.
        $divisions = Report::query()
            ->where('status', '!=', ReportStatus::Draft->value)
            ->whereNotNull('division')
            ->where('division', '!=', '')
            ->distinct()
            ->orderBy('division')
            ->pluck('division');

        return view('admin.reports.index', [
            'reports' => $reports,
            'statuses' => $statuses,
            'categories' => $categories,
            'divisions' => $divisions,
            'filters' => $validated,
            'sort' => $sort,
            'organizations' => Organization::query()->orderBy('name')->get(['uuid', 'name', 'name_bn']),
            'districts' => Report::query()->where('status', '!=', ReportStatus::Draft->value)
                ->whereNotNull('district')->where('district', '!=', '')->distinct()->orderBy('district')->pluck('district'),
        ]);
    }

    /**
     * Display an individual submitted report.
     */
    public function show(
        Report $report,
        AdminReportVerificationService $verificationService,
        AdminReportLifecycleService $lifecycleService
    ): View {
        // Drafts cannot be reviewed by administrators.
        abort_if($report->isDraft(), 404);

        $report->load([
            'institution',
            'statusHistories.actor',
        ]);

        return view('admin.reports.show', [
            'report' => $report,
            'reviewOptions' => $verificationService->availableTransitions($report->status),
            'reviewRevision' => $verificationService->revision($report),
            'lifecycleOptions' => $lifecycleService->availableTransitions($report->status),
            'case' => app(CaseTrackingService::class)->project($report, request()->user()),
        ]);
    }

    /**
     * Save an administrator's verification decision.
     */
    public function updateStatus(
        Request $request,
        Report $report,
        AdminReportVerificationService $verificationService
    ): RedirectResponse {
        // Prevent review of private drafts.
        abort_if($report->isDraft(), 404);

        // Validate the submitted decision and explanation.
        $validated = $request->validate([
            'status' => [
                'required',
                Rule::in([
                    ReportStatus::UnderReview->value,
                    ReportStatus::NeedsInfo->value,
                    ReportStatus::Verified->value,
                    ReportStatus::Rejected->value,
                ]),
            ],

            'note' => [
                'required',
                'string',
                'min:10',
                'max:2000',
            ],
            'review_revision' => ['nullable', 'string', 'regex:/^[a-f0-9]{64}$/'],
            // Structured decision details (Multi-Admin Verification).
            'rejection_category' => [
                // Required by the current decision form (which sends `structured_decision`).
                // Older integrations without the marker keep the original contract.
                Rule::requiredIf(fn (): bool => $request->boolean('structured_decision')
                    && $request->input('status') === ReportStatus::Rejected->value),
                'nullable',
                Rule::in(ReportReviewDecision::REJECTION_CATEGORIES),
            ],
            'internal_note' => ['nullable', 'string', 'max:2000'],
        ], [
            'rejection_category.required' => __('multi_admin.validation.rejection_category'),
            'rejection_category.in' => __('multi_admin.validation.rejection_category'),
            'internal_note.max' => __('multi_admin.validation.internal_note'),
            'status.required' => __('admin.validation.decision_required'),
            'status.in' => __('admin.validation.transition'),
            'note.required' => __('admin.validation.note_length'),
            'note.string' => __('admin.validation.note_length'),
            'note.min' => __('admin.validation.note_length'),
            'note.max' => __('admin.validation.note_length'),
            'review_revision.string' => __('admin.validation.stale_review'),
            'review_revision.regex' => __('admin.validation.stale_review'),
        ]);

        $revision = $validated['review_revision'] ?? null;
        if ($revision === null) {
            // Preserve the original first-decision contract for history-free imports.
            // Once history exists, omitting a snapshot must never bypass stale checks.
            $revision = $verificationService->revision($report);
            if ($report->statusHistories()->exists()) {
                throw ValidationException::withMessages([
                    'status' => __('admin.validation.stale_review'),
                ]);
            }
        }

        // Apply the decision through the secure service.
        // It enforces allowed transitions and records history.
        // The decision and its structured details commit together or not at all.
        DB::transaction(function () use ($report, $request, $validated, $revision, $verificationService): void {
            $status = ReportStatus::from($validated['status']);
            $internalNote = filled($validated['internal_note'] ?? null) ? trim($validated['internal_note']) : null;

            $verificationService->transition(
                $report,
                $request->user(),
                $status,
                $validated['note'],
                $revision,
                $internalNote
            );

            ReportReviewDecision::create([
                'report_id' => $report->getKey(),
                'status_history_id' => $report->statusHistories()->max('id'),
                'admin_id' => $request->user()->getKey(),
                'decision' => $status->value,
                'rejection_category' => $status === ReportStatus::Rejected ? ($validated['rejection_category'] ?? null) : null,
                'internal_note' => $internalNote,
                'created_at' => now(),
            ]);
        }, 3);

        // Return to the report with a translated success message.
        return redirect()
            ->route('admin.reports.show', $report)
            ->with('success', __('admin.review.saved'));
    }
}
