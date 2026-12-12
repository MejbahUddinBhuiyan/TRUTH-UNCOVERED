<?php

namespace App\Services\CitizenVerification;

use App\Enums\CitizenVerificationStatus;
use App\Exceptions\CitizenVerification\VerificationException;
use App\Models\CitizenVerificationRequest;
use App\Models\User;
use App\Notifications\CitizenVerificationStatusChanged;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Administrator decisions on Verified Citizen requests (Member-3).
 *
 * Every decision:
 *   - runs in one transaction with SELECT ... FOR UPDATE on the request and
 *     the citizen's user row,
 *   - checks the allowed state transition,
 *   - checks the version the admin's form was opened with, so a second
 *     admin cannot silently overwrite the first admin's decision,
 *   - updates the request AND the cached users.citizen_verified_at together,
 *   - writes citizen_verification_events and admin_audit_events,
 *   - notifies the citizen after commit (no document details in the message).
 *
 * Approving a citizen never changes their reports, report review, trust
 * scores or moderation status.
 */
class VerificationReviewService
{
    public const REJECTION_REASONS = [
        'unreadable_image',
        'incomplete_document',
        'unsupported_document',
        'information_mismatch',
        'other',
    ];

    public function __construct(
        private readonly NidDocumentStorageService $storage,
        private readonly VerificationAuditTrail $audit,
    ) {}

    public function startReview(CitizenVerificationRequest $request, User $admin, int $version): CitizenVerificationRequest
    {
        return $this->transition($request, $admin, $version, CitizenVerificationStatus::UnderReview, function (CitizenVerificationRequest $locked) use ($admin): array {
            $locked->forceFill(['review_started_by' => $admin->id, 'review_started_at' => now()]);

            return ['event' => 'review_started', 'reason' => null, 'notify' => false];
        });
    }

    public function approve(CitizenVerificationRequest $request, User $admin, int $version, ?string $note): CitizenVerificationRequest
    {
        return $this->transition($request, $admin, $version, CitizenVerificationStatus::Approved, function (CitizenVerificationRequest $locked, User $citizen) use ($admin, $note): array {
            if ($locked->document === null || ! $this->storage->exists($locked->document->storage_key)) {
                throw VerificationException::conflict('document_missing');
            }

            $now = now();
            $locked->forceFill([
                'reviewed_by' => $admin->id,
                'reviewed_at' => $now,
                'internal_note' => $note,
                'active_lock' => null,
            ]);
            $citizen->forceFill(['citizen_verified_at' => $now])->save();
            $this->scheduleRetention($locked, 'approved');

            return ['event' => 'approved', 'reason' => $note, 'notify' => true];
        });
    }

    public function reject(
        CitizenVerificationRequest $request,
        User $admin,
        int $version,
        string $reasonCode,
        string $citizenFeedback,
        ?string $internalNote,
    ): CitizenVerificationRequest {
        return $this->transition($request, $admin, $version, CitizenVerificationStatus::Rejected, function (CitizenVerificationRequest $locked) use ($admin, $reasonCode, $citizenFeedback, $internalNote): array {
            $locked->forceFill([
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'rejection_reason' => $reasonCode,
                'citizen_feedback' => $citizenFeedback,
                'internal_note' => $internalNote,
                'active_lock' => null,
            ]);
            $this->scheduleRetention($locked, 'rejected');

            return ['event' => 'rejected', 'reason' => $reasonCode.($internalNote ? ': '.$internalNote : ''), 'notify' => true];
        });
    }

    public function revoke(CitizenVerificationRequest $request, User $admin, int $version, string $reason): CitizenVerificationRequest
    {
        return $this->transition($request, $admin, $version, CitizenVerificationStatus::Revoked, function (CitizenVerificationRequest $locked, User $citizen) use ($admin, $reason): array {
            $locked->forceFill([
                'revoked_by' => $admin->id,
                'revoked_at' => now(),
                'revocation_reason' => $reason,
            ]);
            // Only the badge is removed. Reports, evidence and the account stay.
            $citizen->forceFill(['citizen_verified_at' => null])->save();
            $this->scheduleRetention($locked, 'revoked');

            return ['event' => 'revoked', 'reason' => $reason, 'notify' => true];
        });
    }

    /**
     * Records that an administrator opened the protected NID image.
     */
    public function recordDocumentView(CitizenVerificationRequest $request, User $admin): void
    {
        $this->audit->record($request, $admin, 'document_viewed', null, null, null, adminAudit: true);
    }

    /**
     * @param  callable(CitizenVerificationRequest, User): array{event: string, reason: ?string, notify: bool}  $apply
     */
    private function transition(
        CitizenVerificationRequest $request,
        User $admin,
        int $version,
        CitizenVerificationStatus $to,
        callable $apply,
    ): CitizenVerificationRequest {
        if (! $admin->isAdmin()) {
            throw new VerificationException('verification.errors.not_found', Response::HTTP_NOT_FOUND);
        }

        [$locked, $outcome] = DB::transaction(function () use ($request, $admin, $version, $to, $apply): array {
            $locked = CitizenVerificationRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $citizen = User::query()->whereKey($locked->user_id)->lockForUpdate()->firstOrFail();

            if ($citizen->id === $admin->id) {
                throw new VerificationException('verification.errors.self_review', Response::HTTP_FORBIDDEN);
            }

            if ($locked->version !== $version) {
                throw VerificationException::conflict('stale_decision');
            }

            if (! $locked->status->canMoveTo($to)) {
                throw VerificationException::conflict('invalid_transition');
            }

            $from = $locked->status;
            $outcome = $apply($locked, $citizen);

            $locked->forceFill(['status' => $to, 'version' => $locked->version + 1])->save();
            $this->audit->record($locked, $admin, $outcome['event'], $from, $to, $outcome['reason'], adminAudit: true);

            return [$locked, $outcome];
        });

        if ($outcome['notify']) {
            $locked->user->notify(new CitizenVerificationStatusChanged($locked->status));
        }

        return $locked->fresh();
    }

    private function scheduleRetention(CitizenVerificationRequest $request, string $decision): void
    {
        $days = (int) config('citizen_verification.retention_days.'.$decision, 30);
        $request->document?->forceFill(['retention_until' => now()->addDays($days)])->save();
    }
}
