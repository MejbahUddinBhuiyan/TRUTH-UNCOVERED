<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Analytics\IncidentAnalyticsRequest;
use App\Services\Analytics\IncidentAnalyticsService;
use Illuminate\Http\JsonResponse;

class IncidentAnalyticsController extends Controller
{
    public function __invoke(IncidentAnalyticsRequest $request, IncidentAnalyticsService $analytics): JsonResponse
    {
        return response()->json(['data' => $analytics->summarize($request->validated())]);
    }
}
