<?php

namespace App\Services\CitizenVerification;

use App\Enums\CitizenVerificationStatus;
use App\Models\AdminAuditEvent;
use App\Models\CitizenVerificationEvent;
use App\Models\CitizenVerificationRequest;
use App\Models\User;

/**
 * Writes verification history (Member-3).
 *
 * Every event goes to citizen_verification_events. Administrative events are
 * also written to the shared, append-only admin_audit_events table, so they
 * appear in the existing Audit Logs page. No image bytes, NID numbers, keys,
 * file paths or session data are ever recorded.
 */
class VerificationAuditTrail
{
    public const ADMIN_ACTIONS = [
        'citizen_verification.review_started',
        'citizen_verification.document_viewed',
        'citizen_verification.approved',
        'citizen_verification.rejected',
        'citizen_verification.revoked',
        'citizen_verification.document_purged',
    ];

    public function record(
        CitizenVerificationRequest $request,
        ?User $actor,
        string $eventType,
        ?CitizenVerificationStatus $from = null,
        ?CitizenVerificationStatus $to = null,
        ?string $reason = null,
        bool $adminAudit = false,
    ): void {
        CitizenVerificationEvent::create([
            'verification_request_id' => $request->id,
            'actor_user_id' => $actor?->id,
            'event_type' => $eventType,
            'previous_status' => $from?->value,
            'new_status' => $to?->value,
            'reason' => $reason,
        ]);

        if (! $adminAudit) {
            return;
        }

        AdminAuditEvent::create([
            'actor_id' => $actor?->id,
            'report_id' => null,
            'action' => 'citizen_verification.'.$eventType,
            'subject_type' => 'citizen_verification',
            'subject_id' => $request->uuid,
            'subject_reference' => $request->public_reference,
            'previous_state' => $from ? ['verification_status' => $from->value] : null,
            'new_state' => $to ? ['verification_status' => $to->value] : ['verification_status' => $request->status->value],
            'reason' => $reason ?? __('verification.events.'.$eventType, [], 'en'),
        ]);
    }
}
