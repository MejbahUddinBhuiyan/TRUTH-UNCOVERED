<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CitizenVerification\StoreCitizenVerificationRequest;
use App\Http\Resources\CitizenVerification\CitizenVerificationResource;
use App\Models\CitizenVerificationRequest;
use App\Services\CitizenVerification\VerificationRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Citizen REST API for the Verified Citizen badge (Member-3). Sanctum token.
 * Administrator decisions are web-only (CSRF-protected forms in the Admin Panel).
 */
class CitizenVerificationController extends Controller
{
    public function __construct(private readonly VerificationRequestService $service) {}

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $current = CitizenVerificationRequest::query()->where('user_id', $user->id)->latest('id')->first();

        return response()->json([
            'data' => [
                'verified_citizen' => $user->isVerifiedCitizen(),
                'verified_at' => $user->citizen_verified_at?->toIso8601String(),
                'current_request' => $current ? new CitizenVerificationResource($current) : null,
            ],
        ]);
    }

    /**
     * multipart/form-data: nid_image (JPEG/PNG), consent=1.
     */
    public function store(StoreCitizenVerificationRequest $request): JsonResponse
    {
        $created = $this->service->submit($request->user(), $request->file('nid_image'));

        return (new CitizenVerificationResource($created))
            ->additional(['message' => __('verification.flash.submitted')])
            ->response()
            ->setStatusCode(201);
    }

    public function cancel(Request $request, CitizenVerificationRequest $verification): CitizenVerificationResource
    {
        Gate::authorize('cancel', $verification);

        return new CitizenVerificationResource($this->service->cancel($verification, $request->user()));
    }
}
