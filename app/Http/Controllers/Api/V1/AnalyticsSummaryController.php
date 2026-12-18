<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Analytics\GenerateAnalyticsSummaryRequest;
use App\Services\Analytics\AnalyticsSummaryPayload;
use App\Services\Analytics\BribeCalculatorService;
use App\Services\Analytics\GeminiSummaryService;
use App\Services\Analytics\IncidentAnalyticsService;
use Illuminate\Http\JsonResponse;
use Throwable;

class AnalyticsSummaryController extends Controller
{
    public function __invoke(
        GenerateAnalyticsSummaryRequest $request,
        IncidentAnalyticsService $incidents,
        BribeCalculatorService $calculator,
        AnalyticsSummaryPayload $builder,
        GeminiSummaryService $gemini
    ): JsonResponse {
        $filters = $request->validated();
        $language = $filters['language'];
        unset($filters['language']);
        $summary = null;
        try {
            if (trim((string) config('services.gemini.api_key')) !== '' && trim((string) config('services.gemini.model')) !== '') {
                // Recompute permissions before any cache lookup. Never accept a
                // client-supplied report, prompt or aggregate snapshot as input.
                $payload = $builder->make($incidents->summarize($filters), $calculator->summarize($filters), $filters, $language);
                $summary = $gemini->summarize($payload, $language);
            }
        } catch (Throwable) {
            // Optional summaries must not expose provider/config/database errors.
        }

        return response()->json(['data' => [
            'status' => $summary === null ? 'unavailable' : 'available',
            'summary' => $summary, 'language' => $language,
        ]], $summary === null ? 503 : 200)->header('Cache-Control', 'no-store');
    }
}
