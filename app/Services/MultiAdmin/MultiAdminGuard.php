<?php

namespace App\Services\MultiAdmin;

use App\Models\AdminAuditEvent;
use App\Models\Report;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/** Small shared helpers for the multi-admin workflow services. */
final class MultiAdminGuard
{
    public static function requireAdmin(?User $user): User
    {
        if ($user === null || ! $user->isAdmin()) {
            throw new AuthorizationException(__('admin.validation.admin_required'));
        }

        return $user;
    }

    /** The single, user-facing concurrency message required for every admin workflow. */
    public static function stale(string $field = 'status'): ValidationException
    {
        return ValidationException::withMessages([$field => __('multi_admin.stale')]);
    }

    public static function clean(?string $value): string
    {
        $value = (string) $value;

        return preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $value) ?? trim($value);
    }

    /** @param array<string, mixed> $previous @param array<string, mixed> $next */
    public static function audit(
        User $actor,
        string $action,
        string $subjectType,
        string $subjectId,
        ?Report $report,
        array $previous,
        array $next,
        string $reason,
        ?string $subjectReference = null
    ): void {
        AdminAuditEvent::create([
            'actor_id' => $actor->getKey(),
            'report_id' => $report?->getKey(),
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'subject_reference' => $subjectReference ?? $report?->reference,
            'previous_state' => $previous,
            'new_state' => $next,
            'reason' => $reason,
            'created_at' => now(),
        ]);
    }
}
