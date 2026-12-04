<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Trust\TrustCompareRequest;
use App\Services\Trust\TrustComparison;
use App\Services\Trust\TrustMethodology;
use Illuminate\Http\JsonResponse;

class TrustController extends Controller
{
    /**
     * GET /api/v1/trust/methodology
     */
    public function methodology(): JsonResponse
    {
        return response()->json(['data' => TrustMethodology::describe()]);
    }

    /**
     * GET /api/v1/trust/compare
     *   ?institutions[]=uuid&institutions[]=uuid   (2–5), or
     *   ?category=…&division=…&district=…         (at least one)
     */
    public function compare(TrustCompareRequest $request, TrustComparison $comparison): JsonResponse
    {
        return response()->json([
            'data' => $comparison->compare($request->validated()),
        ]);
    }
}
