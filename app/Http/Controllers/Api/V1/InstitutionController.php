<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Trust\InstitutionFilterRequest;
use App\Http\Resources\Trust\InstitutionResource;
use App\Models\Institution;
use App\Services\Trust\PublicTrustView;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Public, read-only institution endpoints.
 */
class InstitutionController extends Controller
{
    /**
     * GET /api/v1/institutions
     */
    public function index(InstitutionFilterRequest $request): AnonymousResourceCollection
    {
        $institutions = Institution::query()
            ->active()
            ->filter($request->filters())
            ->with('trustScore')
            ->orderBy('name')
            ->paginate($request->perPage())
            ->withQueryString();

        return InstitutionResource::collection($institutions);
    }

    /**
     * GET /api/v1/institutions/{uuid}
     */
    public function show(Institution $institution): InstitutionResource
    {
        abort_unless($institution->is_active, 404);

        return new InstitutionResource($institution->load('trustScore'));
    }

    /**
     * GET /api/v1/institutions/{uuid}/trust
     */
    public function trust(Institution $institution): JsonResponse
    {
        abort_unless($institution->is_active, 404);

        return response()->json([
            'data' => [
                'institution' => [
                    'uuid' => $institution->uuid,
                    'name' => $institution->name,
                    'division' => $institution->division,
                    'district' => $institution->district,
                ],
                'trust' => PublicTrustView::make($institution->trustScore),
                'notice' => __('trust.notice.fictional'),
            ],
        ]);
    }
}
