<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ReportStateException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ReportFilterRequest;
use App\Http\Requests\Reports\StoreReportRequest;
use App\Http\Requests\Reports\UpdateReportDraftRequest;
use App\Http\Resources\Reports\ReportResource;
use App\Models\Report;
use App\Services\Reports\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reportService
    ) {}

    public function my(ReportFilterRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Report::class);

        $filters = $request->validated();
        $perPage = (int) ($filters['per_page'] ?? 10);

        $reports = Report::query()
            ->forUser($request->user())
            ->with('institution')
            ->filter($filters)
            ->latest('updated_at')
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();

        return ReportResource::collection($reports);
    }

    public function store(StoreReportRequest $request): JsonResponse
    {
        Gate::authorize('create', Report::class);

        try {
            if ($request->isSubmitting()) {
                $report = $this->reportService->createAndSubmit(
                    $request->user(),
                    $request->validated()
                );

                return (new ReportResource($report))
                    ->additional([
                        'message' => __('report_making.flash.submitted'),
                    ])
                    ->response()
                    ->setStatusCode(201);
            }

            $report = $this->reportService->createDraft(
                $request->user(),
                $request->validated()
            );

            return (new ReportResource($report))
                ->additional([
                    'message' => __('report_making.flash.draft_saved'),
                ])
                ->response()
                ->setStatusCode(201);
        } catch (ReportStateException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], $exception->statusCode);
        }
    }

    public function show(Report $report): ReportResource
    {
        Gate::authorize('view', $report);

        $report->load(['institution', 'statusHistories']);

        return new ReportResource($report);
    }

    public function update(UpdateReportDraftRequest $request, Report $report): JsonResponse
    {
        Gate::authorize('update', $report);

        try {
            $updated = $this->reportService->updateDraft(
                $report,
                $request->user(),
                $request->validated()
            );

            return (new ReportResource($updated))
                ->additional([
                    'message' => __('report_making.flash.draft_updated'),
                ])
                ->response()
                ->setStatusCode(200);
        } catch (ReportStateException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], $exception->statusCode);
        }
    }

    public function submit(Report $report): JsonResponse
    {
        Gate::authorize('submit', $report);

        try {
            $submitted = $this->reportService->submitReport(
                $report,
                request()->user()
            );

            return (new ReportResource($submitted))
                ->additional([
                    'message' => __('report_making.flash.submitted'),
                ])
                ->response()
                ->setStatusCode(200);
        } catch (ReportStateException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], $exception->statusCode);
        }
    }

    public function destroy(Report $report): Response|JsonResponse
    {
        Gate::authorize('delete', $report);

        try {
            $this->reportService->deleteDraft($report);

            return response()->noContent();
        } catch (ReportStateException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], $exception->statusCode);
        }
    }
}
