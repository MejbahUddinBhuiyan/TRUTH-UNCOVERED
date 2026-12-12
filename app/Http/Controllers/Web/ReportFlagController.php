<?php

namespace App\Http\Controllers\Web;

use App\Enums\FlagReason;
use App\Exceptions\ModerationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreReportFlagRequest;
use App\Services\Moderation\ReportFlagService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReportFlagController extends Controller
{
    public function __construct(
        private readonly ReportFlagService $flagService
    ) {}

    public function store(StoreReportFlagRequest $request, string $reportIdentifier): JsonResponse|RedirectResponse
    {
        $report = $this->flagService->resolveTarget($reportIdentifier);

        if ($report === null) {
            if ($request->expectsJson()) {
                return response()->json(['message' => __('moderation.errors.report_unavailable')], 404);
            }

            abort(404);
        }

        try {
            $flag = $this->flagService->submitFlag(
                report: $report,
                user: $request->user(),
                reason: FlagReason::from($request->validated('reason')),
                additionalDetails: $request->validated('additional_details')
            );
        } catch (ModerationException $exception) {
            if ($request->expectsJson()) {
                return response()->json([
                    'code' => $exception->errorCode,
                    'message' => $exception->getMessage(),
                ], $exception->statusCode);
            }

            return back()
                ->withInput()
                ->with('flag_error', $exception->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('moderation.messages.flag_submitted'),
                'data' => [
                    'reason' => $flag->reason->value,
                    'reason_label' => $flag->reason->label(),
                    'review_status' => $flag->review_status->value,
                    'created_at' => $flag->created_at?->toIso8601String(),
                ],
            ], 201);
        }

        return back()->with('flag_status', __('moderation.messages.flag_submitted'));
    }

    public function status(Request $request, string $reportIdentifier): JsonResponse
    {
        $report = $this->flagService->resolveTarget($reportIdentifier);

        if ($report === null || ! $this->flagService->isEligibleForFlagging($report)) {
            return response()->json(['message' => __('moderation.errors.report_unavailable')], 404);
        }

        return response()->json([
            'data' => $this->flagService->flagStatusFor($report, $request->user()),
        ]);
    }
}
