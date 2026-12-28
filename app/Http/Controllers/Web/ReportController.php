<?php

namespace App\Http\Controllers\Web;

use App\Enums\IdentityDisplayMode;
use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Exceptions\ReportStateException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ReportFilterRequest;
use App\Http\Requests\Reports\StoreReportFollowUpRequest;
use App\Http\Requests\Reports\StoreReportRequest;
use App\Http\Requests\Reports\UpdateReportDraftRequest;
use App\Models\Institution;
use App\Models\Report;
use App\Services\Reports\CaseTrackingService;
use App\Services\Reports\ReportFollowUpService;
use App\Services\Reports\ReportService;
use App\Support\Bangladesh;
use App\Support\BangladeshGeo;
use App\Support\TrustDisplay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reportService
    ) {}

    public function index(ReportFilterRequest $request): View
    {
        Gate::authorize('viewAny', Report::class);

        $filters = $request->validated();
        $user = $request->user();

        $baseQuery = Report::query()->forUser($user);

        $counts = [
            'total' => (clone $baseQuery)->count(),
            'drafts' => (clone $baseQuery)->where('status', ReportStatus::Draft->value)->count(),
            'submitted' => (clone $baseQuery)->where('status', '!=', ReportStatus::Draft->value)->count(),
        ];

        $reports = (clone $baseQuery)
            ->with('institution')
            ->withMax('followUps', 'submitted_at')
            ->filter($filters)
            ->latest('updated_at')
            ->latest('id')
            ->paginate(9)
            ->withQueryString();

        return view('reports.index', [
            'reports' => $reports,
            'filters' => $filters,
            'counts' => $counts,
            'categories' => ReportCategory::cases(),
            'statuses' => ReportStatus::cases(),
            'divisions' => Bangladesh::divisions(),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Report::class);

        $preselectedCategory = $request->query('category');
        if (! is_string($preselectedCategory) || ! in_array($preselectedCategory, ReportCategory::values(), true)) {
            $preselectedCategory = null;
        }

        return view('reports.create', [
            ...$this->formReferenceData(),
            'preselectedCategory' => $preselectedCategory,
        ]);
    }

    public function store(StoreReportRequest $request): RedirectResponse
    {
        Gate::authorize('create', Report::class);

        try {
            if ($request->isSubmitting()) {
                $report = $this->reportService->createAndSubmit(
                    $request->user(),
                    $request->validated()
                );

                return redirect()
                    ->route('reports.confirmation', $report)
                    ->with('status', __('report_making.flash.submitted'));
            }

            $report = $this->reportService->createDraft(
                $request->user(),
                $request->validated()
            );

            return redirect()
                ->route('reports.edit', $report)
                ->with('status', __('report_making.flash.draft_saved'));
        } catch (ReportStateException $exception) {
            return back()
                ->withInput()
                ->with('error', $exception->getMessage());
        }
    }

    public function show(Report $report): View
    {
        Gate::authorize('view', $report);

        $report->load(['institution', 'statusHistories']);

        return view('reports.show', [
            'report' => $report,
        ]);
    }

    public function edit(Report $report): View|RedirectResponse
    {
        Gate::authorize('update', $report);

        if (! $report->isEditable()) {
            return redirect()
                ->route('reports.show', $report)
                ->with('error', __('report_making.errors.cannot_edit_submitted'));
        }

        return view('reports.edit', [
            'report' => $report->load('institution'),
            ...$this->formReferenceData(),
        ]);
    }

    public function update(UpdateReportDraftRequest $request, Report $report): RedirectResponse
    {
        Gate::authorize('update', $report);

        try {
            $updated = $this->reportService->updateDraft(
                $report,
                $request->user(),
                $request->validated()
            );

            if ($request->isSubmittingAfterSave()) {
                $submitted = $this->reportService->submitReport(
                    $updated,
                    $request->user()
                );

                return redirect()
                    ->route('reports.confirmation', $submitted)
                    ->with('status', __('report_making.flash.submitted'));
            }

            return redirect()
                ->route('reports.edit', $updated)
                ->with('status', __('report_making.flash.draft_updated'));
        } catch (ReportStateException $exception) {
            return redirect()
                ->route('reports.show', $report)
                ->with('error', $exception->getMessage());
        }
    }

    public function submit(Request $request, Report $report): RedirectResponse
    {
        Gate::authorize('submit', $report);

        try {
            $submitted = $this->reportService->submitReport(
                $report,
                $request->user()
            );

            return redirect()
                ->route('reports.confirmation', $submitted)
                ->with('status', __('report_making.flash.submitted'));
        } catch (ReportStateException $exception) {
            return redirect()
                ->route('reports.show', $report)
                ->with('error', $exception->getMessage());
        }
    }

    public function confirmation(Report $report): View|RedirectResponse
    {
        Gate::authorize('view', $report);

        if ($report->isDraft()) {
            return redirect()->route('reports.edit', $report);
        }

        return view('reports.confirmation', [
            'report' => $report->load('institution'),
        ]);
    }

    public function destroy(Report $report): RedirectResponse
    {
        Gate::authorize('delete', $report);

        try {
            $this->reportService->deleteDraft($report);

            return redirect()
                ->route('reports.index')
                ->with('status', __('report_making.flash.draft_deleted'));
        } catch (ReportStateException $exception) {
            return redirect()
                ->route('reports.show', $report)
                ->with('error', $exception->getMessage());
        }
    }

    public function tracking(Request $request, Report $report, CaseTrackingService $tracking): JsonResponse
    {
        Gate::authorize('viewCase', $report);

        return response()->json(['data' => $tracking->project($report, $request->user())])
            ->header('Cache-Control', 'private, no-store');
    }

    public function casePage(Request $request, Report $report, CaseTrackingService $tracking): Response
    {
        Gate::authorize('viewCase', $report);

        return response()->view('reports.case', [
            'report' => $report,
            'case' => $tracking->project($report, $request->user()),
            'reviewExplanation' => $report->statusHistories()->where('to_status', $report->status->value)
                ->latest('id')->value('note'),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function storeFollowUp(StoreReportFollowUpRequest $request, Report $report, ReportFollowUpService $followUps): JsonResponse|RedirectResponse
    {
        try {
            $result = $followUps->submit($report, $request->user(), $request->validated());
        } catch (ReportStateException $exception) {
            if (! $request->expectsJson()) {
                return redirect()->route('reports.case', $report)->withInput()
                    ->with('error', $exception->getMessage());
            }

            return response()->json(['message' => $exception->getMessage()], $exception->statusCode)
                ->header('Cache-Control', 'private, no-store');
        }
        $followUp = $result['follow_up'];

        if (! $request->expectsJson()) {
            return redirect()->route('reports.case', $report)
                ->with('status', __('cases.client.follow_up_saved'));
        }

        return response()->json(['data' => [
            'reference' => $report->reference,
            'created' => $result['created'],
            'follow_up' => [
                'uuid' => $followUp->uuid,
                'content' => $followUp->content,
                'submitted_at' => $followUp->submitted_at->toISOString(),
            ],
        ]], $result['created'] ? 201 : 200)->header('Cache-Control', 'private, no-store');
    }

    /**
     * @return array<string, mixed>
     */
    private function formReferenceData(): array
    {
        $divisionMap = config('bangladesh.divisions', []);
        $localizedDivisionMap = [];

        foreach ($divisionMap as $division => $districts) {
            $divCenter = BangladeshGeo::divisionCentroid($division);
            $localizedDivisionMap[$division] = [
                'label' => TrustDisplay::division($division),
                'center' => $divCenter,
                'districts' => collect($districts)->map(fn (string $district) => [
                    'value' => $district,
                    'label' => TrustDisplay::district($district),
                    'center' => BangladeshGeo::districtCentroid($district),
                ])->values()->all(),
            ];
        }

        $maptilerEnabled = (bool) config('maptiler.enabled', false);
        $publicKey = trim((string) config('maptiler.public_key', ''));
        $style = (string) config('maptiler.style', 'streets-v2');
        if (! in_array($style, config('maptiler.allowed_styles', ['streets-v2']), true)) {
            $style = 'streets-v2';
        }

        return [
            'categories' => ReportCategory::cases(),
            'identityModes' => IdentityDisplayMode::cases(),
            'divisions' => Bangladesh::divisions(),
            'divisionMapJson' => $localizedDivisionMap,
            'mapPickerConfig' => [
                'maptiler_enabled' => $maptilerEnabled && $publicKey !== '',
                'tile_url' => ($maptilerEnabled && $publicKey !== '')
                    ? "https://api.maptiler.com/maps/{$style}/256/{z}/{x}/{y}.png?key={$publicKey}"
                    : null,
                'attribution' => config('maptiler.attribution'),
                'viewport' => config('maptiler.viewport'),
            ],
            'institutions' => Institution::query()
                ->active()
                ->orderBy('name')
                ->get(['id', 'uuid', 'name', 'division', 'district']),
        ];
    }
}
