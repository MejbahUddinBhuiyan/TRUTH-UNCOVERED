<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Services\AdminReportLifecycleService;
use App\Services\AdminReportVerificationService;
use App\Services\Reports\CaseTrackingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        ], [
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
        $verificationService->transition(
            $report,
            $request->user(),
            ReportStatus::from($validated['status']),
            $validated['note'],
            $revision
        );

        // Return to the report with a translated success message.
        return redirect()
            ->route('admin.reports.show', $report)
            ->with('success', __('admin.review.saved'));
    }
}
