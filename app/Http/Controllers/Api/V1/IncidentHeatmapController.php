<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Heatmap\IncidentHeatmapRequest;
use App\Services\Heatmap\IncidentHeatmapService;
use Illuminate\Http\JsonResponse;

class IncidentHeatmapController extends Controller
{
    public function __invoke(IncidentHeatmapRequest $request, IncidentHeatmapService $heatmap): JsonResponse
    {
        return response()
            ->json(['data' => $heatmap->aggregate($request->validated())])
            ->header('Cache-Control', 'public, max-age=60');
    }
}
