<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Trust\InstitutionRequest;
use App\Http\Resources\Trust\AuditLogResource;
use App\Http\Resources\Trust\InstitutionResource;
use App\Http\Resources\Trust\OutcomeFixtureResource;
use App\Models\Institution;
use App\Services\Trust\PublicTrustView;
use App\Services\Trust\TrustScoreRecalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Protected by auth:sanctum + the InstitutionPolicy (admins only).
 */
class TrustAdminController extends Controller
{
    /**
     * POST /api/v1/admin/institutions
     */
    public function store(InstitutionRequest $request): JsonResponse
    {
        $institution = Institution::create($request->validated());

        return (new InstitutionResource($institution->load('trustScore')))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * PATCH /api/v1/admin/institutions/{uuid}
     */
    public function update(InstitutionRequest $request, Institution $institution): InstitutionResource
    {
        $institution->update($request->validated());

        return new InstitutionResource($institution->load('trustScore'));
    }

    /**
     * POST /api/v1/admin/institutions/{uuid}/trust/recalculate
     */
    public function recalculate(
        Request $request,
        Institution $institution,
        TrustScoreRecalculator $recalculator,
    ): JsonResponse {
        $score = $recalculator->recalculate($institution, 'manual_api', $request->user()->id);
        $log = $institution->trustAuditLogs()->latest('id')->first();

        return response()->json([
            'data' => [
                'institution_uuid' => $institution->uuid,
                'trust' => PublicTrustView::make($score),
                'estimate' => $score->estimate,
                'changed' => $log?->changed,
                'audit_log_id' => $log?->id,
            ],
            'message' => __('trust.admin.recalculated'),
        ]);
    }

    /**
     * GET /api/v1/admin/institutions/{uuid}/trust/audit-logs
     */
    public function auditLogs(Institution $institution): AnonymousResourceCollection
    {
        return AuditLogResource::collection(
            $institution->trustAuditLogs()->with('user')->latest('id')->paginate(20)
        );
    }

    /**
     * GET /api/v1/admin/institutions/{uuid}/outcomes
     */
    public function outcomes(Institution $institution): AnonymousResourceCollection
    {
        return OutcomeFixtureResource::collection(
            $institution->caseOutcomes()->with('institution')->latest('id')->paginate(50)
        );
    }
}
