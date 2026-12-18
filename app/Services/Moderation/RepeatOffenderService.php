<?php

namespace App\Services\Moderation;

use App\Enums\UserModerationActionType;
use App\Exceptions\ModerationException;
use App\Models\AdminAuditEvent;
use App\Models\ModerationCase;
use App\Models\ModerationDecision;
use App\Models\User;
use App\Models\UserModerationAction;
use App\Notifications\Moderation\UserModerationActionNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class RepeatOffenderService
{
    public function activeReportingRestriction(User $user): ?UserModerationAction
    {
        return $user->activeModerationRestrictions()
            ->where('action_type', UserModerationActionType::TemporaryReportingRestriction->value)
            ->orderByDesc('expires_at')
            ->first();
    }

    public function activeFlaggingRestriction(User $user): ?UserModerationAction
    {
        return $user->activeModerationRestrictions()
            ->where('action_type', UserModerationActionType::TemporaryFlaggingRestriction->value)
            ->orderByDesc('expires_at')
            ->first();
    }

    /**
     * Count distinct moderation cases where an administrator explicitly
     * confirmed applicable misconduct within the configured review window.
     */
    public function confirmedViolationCount(User $user, ?int $windowDays = null): int
    {
        $days = $windowDays ?? (int) config('moderation.repeat_offender_window_days', 90);

        return (int) ModerationDecision::query()
            ->where('target_user_id', $user->id)
            ->where('confirms_violation', true)
            ->whereNull('overturned_at')
            ->where('created_at', '>=', now()->subDays($days))
            ->distinct('moderation_case_id')
            ->count('moderation_case_id');
    }

    public function recommendationLevel(int $confirmedCount): string
    {
        if ($confirmedCount >= (int) config('moderation.repeat_offender_threshold', 3)) {
            return 'repeat_offender_review';
        }

        if ($confirmedCount >= (int) config('moderation.elevated_review_threshold', 2)) {
            return 'elevated_review';
        }

        if ($confirmedCount >= (int) config('moderation.warning_threshold', 1)) {
            return 'warning_recommended';
        }

        return 'none';
    }

    public function issueAction(
        User $targetUser,
        User $administrator,
        UserModerationActionType $type,
        string $reason,
        ?int $durationDays = null,
        ?ModerationCase $relatedCase = null
    ): UserModerationAction {
        if (! $administrator->isAdmin()) {
            throw new AuthorizationException(__('admin.validation.admin_required'));
        }

        if ($targetUser->isAdmin()) {
            throw new ModerationException(
                __('moderation.errors.cannot_moderate_admin'),
                422,
                'CANNOT_MODERATE_ADMIN'
            );
        }

        $reason = trim($reason);
        $minLen = (int) config('moderation.min_decision_reason_length', 10);
        $maxLen = (int) config('moderation.max_decision_reason_length', 2000);
        $maxDays = (int) config('moderation.max_restriction_days', 365);

        Validator::make(
            [
                'reason' => $reason,
                'duration_days' => $durationDays,
            ],
            [
                'reason' => ['required', 'string', "min:{$minLen}", "max:{$maxLen}"],
                'duration_days' => $type->isRestriction()
                    ? ['required', 'integer', 'min:1', "max:{$maxDays}"]
                    : ['nullable'],
            ]
        )->validate();

        return DB::transaction(function () use ($targetUser, $administrator, $type, $reason, $durationDays, $relatedCase): UserModerationAction {
            $startsAt = now();
            $expiresAt = $type->isRestriction() ? $startsAt->copy()->addDays((int) $durationDays) : null;

            $action = UserModerationAction::create([
                'user_id' => $targetUser->id,
                'administrator_id' => $administrator->id,
                'related_moderation_case_id' => $relatedCase?->id,
                'action_type' => $type->value,
                'reason' => $reason,
                'starts_at' => $startsAt,
                'expires_at' => $expiresAt,
            ]);

            $auditAction = match ($type) {
                UserModerationActionType::Warning => 'moderation.user_warned',
                UserModerationActionType::TemporaryReportingRestriction => 'moderation.reporting_restricted',
                UserModerationActionType::TemporaryFlaggingRestriction => 'moderation.flagging_restricted',
            };

            AdminAuditEvent::create([
                'actor_id' => $administrator->id,
                'report_id' => $relatedCase?->report_id,
                'action' => $auditAction,
                'subject_type' => 'user',
                'subject_id' => (string) $targetUser->id,
                'subject_reference' => 'USR-'.str_pad((string) $targetUser->id, 5, '0', STR_PAD_LEFT),
                'previous_state' => null,
                'new_state' => [
                    'action_type' => $type->value,
                    'expires_at' => $expiresAt?->toIso8601String(),
                ],
                'reason' => $reason,
                'created_at' => now(),
            ]);

            $eventKind = $type === UserModerationActionType::Warning ? 'warning_issued' : 'restriction_issued';
            $targetUser->notify(new UserModerationActionNotification(
                $type->value,
                $eventKind,
                $expiresAt?->toIso8601String()
            ));

            return $action;
        }, 3);
    }

    public function revokeAction(UserModerationAction $action, User $administrator, string $reason): UserModerationAction
    {
        if (! $administrator->isAdmin()) {
            throw new AuthorizationException(__('admin.validation.admin_required'));
        }

        $reason = trim($reason);
        $minLen = (int) config('moderation.min_decision_reason_length', 10);
        $maxLen = (int) config('moderation.max_decision_reason_length', 2000);

        Validator::make(
            ['reason' => $reason],
            ['reason' => ['required', 'string', "min:{$minLen}", "max:{$maxLen}"]]
        )->validate();

        return DB::transaction(function () use ($action, $administrator, $reason): UserModerationAction {
            $locked = UserModerationAction::query()
                ->whereKey($action->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->revoked_at !== null) {
                throw new ModerationException(
                    __('moderation.errors.already_revoked'),
                    409,
                    'ALREADY_REVOKED'
                );
            }

            if (! $locked->action_type->isRestriction()) {
                throw new ModerationException(
                    __('moderation.errors.cannot_revoke_warning'),
                    422,
                    'CANNOT_REVOKE_WARNING'
                );
            }

            $locked->forceFill([
                'revoked_at' => now(),
                'revoked_by' => $administrator->id,
                'revocation_reason' => $reason,
            ])->save();

            AdminAuditEvent::create([
                'actor_id' => $administrator->id,
                'report_id' => $locked->relatedCase?->report_id,
                'action' => 'moderation.restriction_revoked',
                'subject_type' => 'user',
                'subject_id' => (string) $locked->user_id,
                'subject_reference' => 'USR-'.str_pad((string) $locked->user_id, 5, '0', STR_PAD_LEFT),
                'previous_state' => [
                    'action_type' => $locked->action_type->value,
                    'revoked' => false,
                ],
                'new_state' => [
                    'action_type' => $locked->action_type->value,
                    'revoked' => true,
                ],
                'reason' => $reason,
                'created_at' => now(),
            ]);

            $locked->user?->notify(new UserModerationActionNotification(
                $locked->action_type->value,
                'restriction_revoked'
            ));

            return $locked->refresh();
        }, 3);
    }

    /**
     * Query accounts that have at least one confirmed violation, warning, or restriction.
     *
     * @param  array{search?: ?string, status?: ?string}  $filters
     */
    public function offendersQuery(array $filters = []): Builder
    {
        $windowCutoff = now()->subDays((int) config('moderation.repeat_offender_window_days', 90));

        $query = User::query()
            ->where('is_admin', false)
            ->where(function (Builder $builder): void {
                $builder->whereHas('confirmedModerationViolations')
                    ->orWhereHas('moderationActions');
            })
            ->withCount([
                'confirmedModerationViolations as confirmed_violations_count' => function (Builder $q) use ($windowCutoff): void {
                    $q->where('created_at', '>=', $windowCutoff);
                },
                'moderationActions as warnings_count' => function (Builder $q): void {
                    $q->where('action_type', UserModerationActionType::Warning->value);
                },
                'moderationActions as active_restrictions_count' => function (Builder $q): void {
                    $q->activeRestrictions();
                },
            ]);

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $pattern = '%'.$search.'%';
            $query->where(function (Builder $q) use ($pattern, $search): void {
                $q->where('name', 'like', $pattern)
                    ->orWhere('email', 'like', $pattern);
                if (ctype_digit($search)) {
                    $q->orWhere('id', (int) $search);
                }
            });
        }

        if (($filters['status'] ?? null) === 'restricted') {
            $query->whereHas('activeModerationRestrictions');
        } elseif (($filters['status'] ?? null) === 'recommended') {
            $threshold = (int) config('moderation.repeat_offender_threshold', 3);
            $query->whereHas('confirmedModerationViolations', function (Builder $q) use ($windowCutoff): void {
                $q->where('created_at', '>=', $windowCutoff);
            }, '>=', $threshold);
        }

        return $query->orderByDesc('confirmed_violations_count')
            ->orderByDesc('active_restrictions_count')
            ->orderBy('id');
    }
}
