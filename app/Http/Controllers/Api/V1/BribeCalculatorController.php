<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Analytics\IncidentAnalyticsRequest;
use App\Services\Analytics\BribeCalculatorService;
use Illuminate\Http\JsonResponse;

class BribeCalculatorController extends Controller
{
    public function __invoke(IncidentAnalyticsRequest $request, BribeCalculatorService $calculator): JsonResponse
    {
        return response()->json(['data' => $calculator->summarize($request->validated())])
            ->header('Cache-Control', 'no-store');
    }
}
