<?php

namespace App\Policies;

use App\Enums\CitizenVerificationStatus;
use App\Models\CitizenVerificationRequest;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Who may see or act on a Verified Citizen request (Member-3).
 *
 * - A citizen sees only their own requests. Anyone else gets 404 so the
 *   existence of a request is not revealed.
 * - Only administrators review, and never their own request.
 * - The NID image is checked on EVERY document request, not just when the
 *   review page opens.
 */
class CitizenVerificationRequestPolicy
{
    public function view(User $user, CitizenVerificationRequest $request): Response
    {
        return $request->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function cancel(User $user, CitizenVerificationRequest $request): Response
    {
        if ($request->user_id !== $user->id) {
            return Response::denyAsNotFound();
        }

        return $request->status === CitizenVerificationStatus::Pending
            ? Response::allow()
            : Response::deny(__('verification.errors.cannot_cancel'));
    }

    public function review(User $user, CitizenVerificationRequest $request): Response
    {
        if (! $user->isAdmin()) {
            return Response::denyAsNotFound();
        }

        return $request->user_id === $user->id
            ? Response::deny(__('verification.errors.self_review'))
            : Response::allow();
    }

    public function viewDocument(User $user, CitizenVerificationRequest $request): Response
    {
        return $this->review($user, $request);
    }
}
