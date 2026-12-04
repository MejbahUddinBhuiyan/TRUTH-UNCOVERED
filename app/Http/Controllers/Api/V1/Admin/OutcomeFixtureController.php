<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Trust\OutcomeFixtureRequest;
use App\Http\Resources\Trust\OutcomeFixtureResource;
use App\Models\VerifiedCaseOutcome;
use App\Services\Trust\OutcomeFixtureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Manage SYNTHETIC development fixtures. Each save or delete
 * recalculates the affected institution automatically (observer).
 */
class OutcomeFixtureController extends Controller
{
    public function __construct(
        private readonly OutcomeFixtureService $fixtures,
    ) {}

    /**
     * POST /api/v1/admin/outcome-fixtures
     */
    public function store(OutcomeFixtureRequest $request): JsonResponse
    {
        $outcome = $this->fixtures->create($request->validated(), $request->user()->id);

        return (new OutcomeFixtureResource($outcome->load('institution')))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * PATCH /api/v1/admin/outcome-fixtures/{id}
     */
    public function update(OutcomeFixtureRequest $request, VerifiedCaseOutcome $outcome): OutcomeFixtureResource
    {
        $this->fixtures->update($outcome, $request->validated(), $request->user()->id);

        return new OutcomeFixtureResource($outcome->load('institution'));
    }

    /**
     * DELETE /api/v1/admin/outcome-fixtures/{id}
     */
    public function destroy(VerifiedCaseOutcome $outcome): Response
    {
        $outcome->delete();

        return response()->noContent();
    }
}
