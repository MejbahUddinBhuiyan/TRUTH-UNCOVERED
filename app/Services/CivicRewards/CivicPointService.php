<?php

namespace App\Services\CivicRewards;

use App\Contracts\EligibleContributionContract;
use App\Enums\CivicContributionType;
use App\Enums\CivicTransactionType;
use App\Enums\ReportStatus;
use App\Exceptions\CivicRewardsException;
use App\Models\AdminAuditEvent;
use App\Models\Article;
use App\Models\Badge;
use App\Models\CivicContributionApproval;
use App\Models\CivicPointTransaction;
use App\Models\ContributorApproval;
use App\Models\Report;
use App\Models\ReportFollowUp;
use App\Models\User;
use App\Notifications\CivicRewards\CivicPointReversedNotification;
use App\Notifications\CivicRewards\CivicPointsEarnedNotification;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CivicPointService
{
    public function __construct(
        private readonly BadgeEvaluationService $badges,
        private readonly LeaderboardService $leaderboard,
    ) {}

    /**
     * Approve a citizen follow-up as useful and atomically award civic points.
     *
     * @return array{approval: CivicContributionApproval, transaction: CivicPointTransaction, awarded_badges: list<Badge>}
     */
    public function approveAndAwardFollowUp(ReportFollowUp $followUp, User $admin, string $reason): array
    {
        $this->assertAdmin($admin);
        $cleanReason = $this->normalizeReason($reason, 'civic_rewards.errors.reason_required');

        $result = DB::transaction(function () use ($followUp, $admin, $cleanReason): array {
            /** @var ReportFollowUp $lockedFollowUp */
            $lockedFollowUp = ReportFollowUp::query()
                ->whereKey($followUp->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $lockedFollowUp->user_id === (int) $admin->getKey()) {
                throw new CivicRewardsException(__('civic_rewards.errors.self_approval_forbidden'), 403);
            }

            /** @var Report $report */
            $report = Report::query()->withTrashed()->findOrFail($lockedFollowUp->report_id);
            if ($report->trashed() || $report->status === ReportStatus::Draft) {
                throw new CivicRewardsException(__('civic_rewards.errors.report_not_eligible'), 422);
            }

            /** @var User $contributor */
            $contributor = User::query()->whereKey($lockedFollowUp->user_id)->lockForUpdate()->firstOrFail();
            if ($contributor->isAdmin()) {
                throw new CivicRewardsException(__('civic_rewards.errors.admin_not_eligible_for_points'), 422);
            }

            if ($lockedFollowUp->approval_status === 'approved') {
                throw new CivicRewardsException(__('civic_rewards.errors.follow_up_already_approved'), 409);
            }

            $existingApproval = CivicContributionApproval::query()
                ->where('contribution_type', CivicContributionType::ApprovedFollowUp->value)
                ->where('contribution_reference', $lockedFollowUp->uuid)
                ->lockForUpdate()
                ->first();

            if ($existingApproval !== null && $existingApproval->reapproval_blocked && ! (bool) config('civic_rewards.allow_reapproval_after_invalidation', false)) {
                throw new CivicRewardsException(__('civic_rewards.errors.reapproval_blocked'), 409);
            }

            $previousStatus = $lockedFollowUp->approval_status ?? 'pending';
            $now = Carbon::now();

            $lockedFollowUp->forceFill([
                'approval_status' => 'approved',
                'useful_approved_at' => $now,
                'useful_approved_by' => $admin->getKey(),
                'approval_reason' => $cleanReason,
            ])->save();

            $approval = $this->upsertApproval(
                existing: $existingApproval,
                userId: $contributor->getKey(),
                type: CivicContributionType::ApprovedFollowUp,
                reference: $lockedFollowUp->uuid,
                adminId: $admin->getKey(),
                reason: $cleanReason,
                now: $now
            );

            $points = CivicContributionType::ApprovedFollowUp->points();
            $transaction = $this->createAwardTransaction(
                user: $contributor,
                type: CivicContributionType::ApprovedFollowUp,
                reference: $lockedFollowUp->uuid,
                points: $points,
                admin: $admin,
                reason: $cleanReason,
                now: $now
            );

            $newlyAwardedBadges = $this->badges->syncForUser($contributor);

            AdminAuditEvent::create([
                'actor_id' => $admin->getKey(),
                'report_id' => $report->getKey(),
                'action' => 'civic_points.follow_up_approved',
                'subject_type' => 'civic_contribution',
                'subject_id' => (string) $approval->getKey(),
                'subject_reference' => $lockedFollowUp->uuid,
                'previous_state' => ['status' => $previousStatus, 'points' => 0],
                'new_state' => ['status' => 'approved', 'points' => $points],
                'reason' => $cleanReason,
                'created_at' => $now,
            ]);

            return [
                'contributor' => $contributor,
                'approval' => $approval,
                'transaction' => $transaction,
                'awarded_badges' => $newlyAwardedBadges,
            ];
        });

        $this->leaderboard->invalidateCache();
        $this->dispatchAwardNotifications(
            contributor: $result['contributor'],
            transaction: $result['transaction'],
        );

        return [
            'approval' => $result['approval'],
            'transaction' => $result['transaction'],
            'awarded_badges' => $result['awarded_badges'],
        ];
    }

    /**
     * Automatically award civic points (+25) when an approved contributor's Legal Awareness
     * article is published (inside an active database transaction). Idempotent and rollback-safe.
     *
     * @return array{approval: CivicContributionApproval, transaction: CivicPointTransaction, awarded_badges: list<Badge>}|null
     */
    public function awardPublishedArticle(Article $article, ?User $actingAdmin = null): ?array
    {
        $result = DB::transaction(function () use ($article, $actingAdmin): ?array {
            /** @var Article $lockedArticle */
            $lockedArticle = Article::query()
                ->whereKey($article->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedArticle->status !== Article::PUBLISHED || $lockedArticle->published_at === null || $lockedArticle->author_id === null) {
                return null;
            }

            /** @var ?User $contributor */
            $contributor = User::query()->whereKey($lockedArticle->author_id)->lockForUpdate()->first();
            if ($contributor === null || $contributor->isAdmin()) {
                return null;
            }

            $contributorApproval = ContributorApproval::query()
                ->with('approver')
                ->where('user_id', $contributor->getKey())
                ->whereNull('revoked_at')
                ->orderByDesc('approved_at')
                ->first();

            if ($contributorApproval === null) {
                return null;
            }

            $approvingAdmin = ($actingAdmin !== null && $actingAdmin->isAdmin())
                ? $actingAdmin
                : ($contributorApproval->approver?->isAdmin() ? $contributorApproval->approver : null);

            if ($approvingAdmin !== null && (int) $approvingAdmin->getKey() === (int) $contributor->getKey()) {
                return null;
            }

            $reference = $lockedArticle->civicContributionReference();

            $existingApproval = CivicContributionApproval::query()
                ->where('contribution_type', CivicContributionType::ApprovedArticle->value)
                ->where('contribution_reference', $reference)
                ->lockForUpdate()
                ->first();

            if ($existingApproval?->approval_status === 'approved') {
                return null;
            }

            if ($existingApproval !== null && $existingApproval->reapproval_blocked && ! (bool) config('civic_rewards.allow_reapproval_after_invalidation', false)) {
                return null;
            }

            $lockKey = CivicPointTransaction::awardLockKeyFor(CivicContributionType::ApprovedArticle, $reference);
            if (CivicPointTransaction::query()->where('active_award_lock_key', $lockKey)->exists()) {
                return null;
            }

            $previousStatus = $existingApproval?->approval_status ?? 'pending';
            $now = Carbon::now();
            $reason = 'Published Legal Awareness article: '.($lockedArticle->title_en ?: $lockedArticle->slug);

            $approval = $this->upsertApproval(
                existing: $existingApproval,
                userId: $contributor->getKey(),
                type: CivicContributionType::ApprovedArticle,
                reference: $reference,
                adminId: $approvingAdmin?->getKey(),
                reason: $reason,
                now: $now
            );

            $points = CivicContributionType::ApprovedArticle->points();
            $transaction = $this->createAwardTransaction(
                user: $contributor,
                type: CivicContributionType::ApprovedArticle,
                reference: $reference,
                points: $points,
                admin: $approvingAdmin,
                reason: $reason,
                now: $now
            );

            $newlyAwardedBadges = $this->badges->syncForUser($contributor);

            if ($approvingAdmin !== null) {
                AdminAuditEvent::create([
                    'actor_id' => $approvingAdmin->getKey(),
                    'report_id' => null,
                    'action' => 'civic_points.contribution_approved',
                    'subject_type' => 'civic_contribution',
                    'subject_id' => (string) $approval->getKey(),
                    'subject_reference' => $reference,
                    'previous_state' => ['status' => $previousStatus, 'points' => 0],
                    'new_state' => ['status' => 'approved', 'points' => $points],
                    'reason' => $reason,
                    'created_at' => $now,
                ]);
            }

            return [
                'contributor' => $contributor,
                'approval' => $approval,
                'transaction' => $transaction,
                'awarded_badges' => $newlyAwardedBadges,
            ];
        });

        if ($result === null) {
            return null;
        }

        DB::afterCommit(function () use ($result): void {
            $this->leaderboard->invalidateCache();
            $this->dispatchAwardNotifications(
                contributor: $result['contributor'],
                transaction: $result['transaction'],
            );
        });

        return [
            'approval' => $result['approval'],
            'transaction' => $result['transaction'],
            'awarded_badges' => $result['awarded_badges'],
        ];
    }

    /**
     * Reverse active civic points for an article when it is unpublished, archived, or returned to draft.
     *
     * @return array{approval: CivicContributionApproval, reversal: CivicPointTransaction, revoked_badges: list<Badge>}|null
     */
    public function revokePublishedArticle(
        Article $article,
        ?User $actingAdmin = null,
        string $reason = 'Published educational article removed from public visibility',
        bool $blockReapproval = false
    ): ?array {
        $cleanReason = $this->normalizeReason($reason, 'civic_rewards.errors.invalidation_reason_required');

        $result = DB::transaction(function () use ($article, $actingAdmin, $cleanReason, $blockReapproval): ?array {
            $reference = $article->civicContributionReference();

            /** @var ?CivicContributionApproval $lockedApproval */
            $lockedApproval = CivicContributionApproval::query()
                ->where('contribution_type', CivicContributionType::ApprovedArticle->value)
                ->where('contribution_reference', $reference)
                ->where('approval_status', 'approved')
                ->lockForUpdate()
                ->first();

            if ($lockedApproval === null) {
                return null;
            }

            /** @var User $contributor */
            $contributor = User::query()->whereKey($lockedApproval->user_id)->lockForUpdate()->firstOrFail();
            $actor = ($actingAdmin !== null && $actingAdmin->isAdmin()) ? $actingAdmin : null;
            if ($actor !== null && (int) $actor->getKey() === (int) $contributor->getKey()) {
                return null;
            }

            $previousStatus = $lockedApproval->approval_status;
            $now = Carbon::now();

            $reversal = $this->reverseActiveAwardTransaction(
                user: $contributor,
                type: CivicContributionType::ApprovedArticle,
                reference: $reference,
                admin: $actor,
                reason: $cleanReason,
                now: $now
            );

            if ($reversal === null) {
                return null;
            }

            $lockedApproval->forceFill([
                'approval_status' => 'invalidated',
                'invalidated_by' => $actor?->getKey(),
                'invalidated_at' => $now,
                'invalidation_reason' => $cleanReason,
                'reapproval_blocked' => $blockReapproval,
            ])->save();

            $this->badges->syncForUser($contributor, $cleanReason);

            if ($actor !== null) {
                AdminAuditEvent::create([
                    'actor_id' => $actor->getKey(),
                    'report_id' => null,
                    'action' => 'civic_points.reward_reversed',
                    'subject_type' => 'civic_contribution',
                    'subject_id' => (string) $lockedApproval->getKey(),
                    'subject_reference' => $reference,
                    'previous_state' => ['status' => $previousStatus, 'points' => abs($reversal->points)],
                    'new_state' => ['status' => 'invalidated', 'points' => 0],
                    'reason' => $cleanReason,
                    'created_at' => $now,
                ]);
            }

            return [
                'contributor' => $contributor,
                'approval' => $lockedApproval,
                'reversal' => $reversal,
                'revoked_badges' => [],
            ];
        });

        if ($result === null) {
            return null;
        }

        DB::afterCommit(function () use ($result): void {
            $this->leaderboard->invalidateCache();
            $this->sendUniqueDatabaseNotification(
                $result['contributor'],
                new CivicPointReversedNotification(
                    pointsDelta: $result['reversal']->points,
                    eventKey: 'reversal:'.$result['reversal']->uuid,
                    kind: 'point_reversed',
                ),
                'reversal:'.$result['reversal']->uuid
            );
        });

        return [
            'approval' => $result['approval'],
            'reversal' => $result['reversal'],
            'revoked_badges' => $result['revoked_badges'],
        ];
    }

    /**
     * Invalidate a follow-up (and reverse any active civic points previously awarded for it).
     *
     * @return array{approval: CivicContributionApproval, reversal: ?CivicPointTransaction, revoked_badges: list<Badge>}
     */
    public function invalidateFollowUp(ReportFollowUp $followUp, User $admin, string $reason, bool $blockReapproval = true): array
    {
        $this->assertAdmin($admin);
        $cleanReason = $this->normalizeReason($reason, 'civic_rewards.errors.invalidation_reason_required');

        $result = DB::transaction(function () use ($followUp, $admin, $cleanReason, $blockReapproval): array {
            /** @var ReportFollowUp $lockedFollowUp */
            $lockedFollowUp = ReportFollowUp::query()
                ->whereKey($followUp->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $lockedFollowUp->user_id === (int) $admin->getKey()) {
                throw new CivicRewardsException(__('civic_rewards.errors.self_approval_forbidden'), 403);
            }

            if ($lockedFollowUp->approval_status === 'invalidated') {
                throw new CivicRewardsException(__('civic_rewards.errors.already_invalidated'), 409);
            }

            /** @var User $contributor */
            $contributor = User::query()->whereKey($lockedFollowUp->user_id)->lockForUpdate()->firstOrFail();
            $previousStatus = $lockedFollowUp->approval_status ?? 'pending';
            $now = Carbon::now();

            $lockedFollowUp->forceFill([
                'approval_status' => 'invalidated',
                'approval_reason' => $cleanReason,
            ])->save();

            $approval = CivicContributionApproval::query()
                ->where('contribution_type', CivicContributionType::ApprovedFollowUp->value)
                ->where('contribution_reference', $lockedFollowUp->uuid)
                ->lockForUpdate()
                ->first();

            if ($approval === null) {
                $approval = CivicContributionApproval::create([
                    'user_id' => $contributor->getKey(),
                    'contribution_type' => CivicContributionType::ApprovedFollowUp,
                    'contribution_reference' => $lockedFollowUp->uuid,
                    'approval_status' => 'invalidated',
                    'invalidated_by' => $admin->getKey(),
                    'invalidated_at' => $now,
                    'invalidation_reason' => $cleanReason,
                    'reapproval_blocked' => $blockReapproval,
                ]);
            } else {
                $approval->forceFill([
                    'approval_status' => 'invalidated',
                    'invalidated_by' => $admin->getKey(),
                    'invalidated_at' => $now,
                    'invalidation_reason' => $cleanReason,
                    'reapproval_blocked' => $blockReapproval,
                ])->save();
            }

            $reversal = $this->reverseActiveAwardTransaction(
                user: $contributor,
                type: CivicContributionType::ApprovedFollowUp,
                reference: $lockedFollowUp->uuid,
                admin: $admin,
                reason: $cleanReason,
                now: $now
            );

            $this->badges->syncForUser($contributor, $cleanReason);

            AdminAuditEvent::create([
                'actor_id' => $admin->getKey(),
                'report_id' => $lockedFollowUp->report_id,
                'action' => 'civic_points.follow_up_invalidated',
                'subject_type' => 'civic_contribution',
                'subject_id' => (string) $approval->getKey(),
                'subject_reference' => $lockedFollowUp->uuid,
                'previous_state' => ['status' => $previousStatus, 'points' => $reversal ? abs($reversal->points) : 0],
                'new_state' => ['status' => 'invalidated', 'points' => 0],
                'reason' => $cleanReason,
                'created_at' => $now,
            ]);

            return [
                'contributor' => $contributor,
                'approval' => $approval,
                'reversal' => $reversal,
                'revoked_badges' => [],
            ];
        });

        $this->leaderboard->invalidateCache();

        if ($result['reversal'] !== null) {
            $this->sendUniqueDatabaseNotification(
                $result['contributor'],
                new CivicPointReversedNotification(
                    pointsDelta: $result['reversal']->points,
                    eventKey: 'reversal:'.$result['reversal']->uuid,
                    kind: 'point_reversed',
                ),
                'reversal:'.$result['reversal']->uuid
            );
        }

        return [
            'approval' => $result['approval'],
            'reversal' => $result['reversal'],
            'revoked_badges' => $result['revoked_badges'],
        ];
    }

    /**
     * Contract-driven entry point for Educational Articles (and future eligible contribution types).
     *
     * @return array{approval: CivicContributionApproval, transaction: CivicPointTransaction, awarded_badges: list<Badge>}
     */
    public function awardApprovedContribution(EligibleContributionContract $contribution, User $admin, ?string $reason = null): array
    {
        $this->assertAdmin($admin);

        $dto = $contribution->toEligibleContribution();
        if (! $dto->isApproved) {
            throw new CivicRewardsException(__('civic_rewards.errors.contribution_not_approved'), 422);
        }
        if ($dto->type === CivicContributionType::AdminAdjustment) {
            throw new CivicRewardsException(__('civic_rewards.errors.invalid_contribution_type'), 422);
        }
        if ($dto->userId === (int) $admin->getKey()) {
            throw new CivicRewardsException(__('civic_rewards.errors.self_approval_forbidden'), 403);
        }

        $cleanReason = $this->normalizeReason($reason ?? $dto->reason ?? '', 'civic_rewards.errors.reason_required');

        $result = DB::transaction(function () use ($dto, $admin, $cleanReason): array {
            /** @var User $contributor */
            $contributor = User::query()->whereKey($dto->userId)->lockForUpdate()->firstOrFail();
            if ($contributor->isAdmin()) {
                throw new CivicRewardsException(__('civic_rewards.errors.admin_not_eligible_for_points'), 422);
            }

            $existingApproval = CivicContributionApproval::query()
                ->where('contribution_type', $dto->type->value)
                ->where('contribution_reference', $dto->reference)
                ->lockForUpdate()
                ->first();

            if ($existingApproval?->approval_status === 'approved') {
                throw new CivicRewardsException(__('civic_rewards.errors.contribution_already_awarded'), 409);
            }

            if ($existingApproval !== null && $existingApproval->reapproval_blocked && ! (bool) config('civic_rewards.allow_reapproval_after_invalidation', false)) {
                throw new CivicRewardsException(__('civic_rewards.errors.reapproval_blocked'), 409);
            }

            $previousStatus = $existingApproval?->approval_status ?? 'pending';
            $now = Carbon::now();

            $approval = $this->upsertApproval(
                existing: $existingApproval,
                userId: $contributor->getKey(),
                type: $dto->type,
                reference: $dto->reference,
                adminId: $admin->getKey(),
                reason: $cleanReason,
                now: $now
            );

            $points = $dto->type->points();
            $transaction = $this->createAwardTransaction(
                user: $contributor,
                type: $dto->type,
                reference: $dto->reference,
                points: $points,
                admin: $admin,
                reason: $cleanReason,
                now: $now
            );

            $newlyAwardedBadges = $this->badges->syncForUser($contributor);

            AdminAuditEvent::create([
                'actor_id' => $admin->getKey(),
                'report_id' => null,
                'action' => 'civic_points.contribution_approved',
                'subject_type' => 'civic_contribution',
                'subject_id' => (string) $approval->getKey(),
                'subject_reference' => $dto->reference,
                'previous_state' => ['status' => $previousStatus, 'points' => 0],
                'new_state' => ['status' => 'approved', 'points' => $points],
                'reason' => $cleanReason,
                'created_at' => $now,
            ]);

            return [
                'contributor' => $contributor,
                'approval' => $approval,
                'transaction' => $transaction,
                'awarded_badges' => $newlyAwardedBadges,
            ];
        });

        $this->leaderboard->invalidateCache();
        $this->dispatchAwardNotifications(
            contributor: $result['contributor'],
            transaction: $result['transaction'],
        );

        return [
            'approval' => $result['approval'],
            'transaction' => $result['transaction'],
            'awarded_badges' => $result['awarded_badges'],
        ];
    }

    /**
     * Invalidate an approved contribution ledger record and reverse its points.
     *
     * @return array{approval: CivicContributionApproval, reversal: CivicPointTransaction, revoked_badges: list<Badge>}
     */
    public function invalidateContribution(CivicContributionApproval $approval, User $admin, string $reason, bool $blockReapproval = true): array
    {
        if ($approval->contribution_type === CivicContributionType::ApprovedFollowUp) {
            $followUp = ReportFollowUp::query()->where('uuid', $approval->contribution_reference)->first();
            if ($followUp !== null) {
                $followUpResult = $this->invalidateFollowUp($followUp, $admin, $reason, $blockReapproval);
                if ($followUpResult['reversal'] === null) {
                    throw new CivicRewardsException(__('civic_rewards.errors.no_active_award_to_reverse'), 409);
                }

                return $followUpResult;
            }
        }

        $this->assertAdmin($admin);
        $cleanReason = $this->normalizeReason($reason, 'civic_rewards.errors.invalidation_reason_required');

        $result = DB::transaction(function () use ($approval, $admin, $cleanReason, $blockReapproval): array {
            /** @var CivicContributionApproval $lockedApproval */
            $lockedApproval = CivicContributionApproval::query()
                ->whereKey($approval->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $lockedApproval->user_id === (int) $admin->getKey()) {
                throw new CivicRewardsException(__('civic_rewards.errors.self_approval_forbidden'), 403);
            }

            if ($lockedApproval->approval_status === 'invalidated') {
                throw new CivicRewardsException(__('civic_rewards.errors.already_invalidated'), 409);
            }

            /** @var User $contributor */
            $contributor = User::query()->whereKey($lockedApproval->user_id)->lockForUpdate()->firstOrFail();
            $previousStatus = $lockedApproval->approval_status;
            $now = Carbon::now();

            $reversal = $this->reverseActiveAwardTransaction(
                user: $contributor,
                type: $lockedApproval->contribution_type,
                reference: $lockedApproval->contribution_reference,
                admin: $admin,
                reason: $cleanReason,
                now: $now
            );

            if ($reversal === null) {
                throw new CivicRewardsException(__('civic_rewards.errors.no_active_award_to_reverse'), 409);
            }

            $lockedApproval->forceFill([
                'approval_status' => 'invalidated',
                'invalidated_by' => $admin->getKey(),
                'invalidated_at' => $now,
                'invalidation_reason' => $cleanReason,
                'reapproval_blocked' => $blockReapproval,
            ])->save();

            $this->badges->syncForUser($contributor, $cleanReason);

            AdminAuditEvent::create([
                'actor_id' => $admin->getKey(),
                'report_id' => null,
                'action' => 'civic_points.reward_reversed',
                'subject_type' => 'civic_contribution',
                'subject_id' => (string) $lockedApproval->getKey(),
                'subject_reference' => $lockedApproval->contribution_reference,
                'previous_state' => ['status' => $previousStatus, 'points' => abs($reversal->points)],
                'new_state' => ['status' => 'invalidated', 'points' => 0],
                'reason' => $cleanReason,
                'created_at' => $now,
            ]);

            return [
                'contributor' => $contributor,
                'approval' => $lockedApproval,
                'reversal' => $reversal,
                'revoked_badges' => [],
            ];
        });

        $this->leaderboard->invalidateCache();

        $this->sendUniqueDatabaseNotification(
            $result['contributor'],
            new CivicPointReversedNotification(
                pointsDelta: $result['reversal']->points,
                eventKey: 'reversal:'.$result['reversal']->uuid,
                kind: 'point_reversed',
            ),
            'reversal:'.$result['reversal']->uuid
        );

        return [
            'approval' => $result['approval'],
            'reversal' => $result['reversal'],
            'revoked_badges' => $result['revoked_badges'],
        ];
    }

    /**
     * Explicit administrative point adjustment (positive or negative) recorded immutably.
     */
    public function adminAdjustment(User $contributor, int $pointsDelta, User $admin, string $reason): CivicPointTransaction
    {
        $this->assertAdmin($admin);

        if ((int) $contributor->getKey() === (int) $admin->getKey()) {
            throw new CivicRewardsException(__('civic_rewards.errors.self_adjustment_forbidden'), 403);
        }

        if ($contributor->isAdmin()) {
            throw new CivicRewardsException(__('civic_rewards.errors.admin_not_eligible_for_points'), 422);
        }

        if ($pointsDelta === 0 || abs($pointsDelta) > (int) config('civic_rewards.max_adjustment_points', 250)) {
            throw new CivicRewardsException(__('civic_rewards.errors.invalid_adjustment_amount'), 422);
        }

        $cleanReason = $this->normalizeReason($reason, 'civic_rewards.errors.adjustment_reason_required');

        $result = DB::transaction(function () use ($contributor, $pointsDelta, $admin, $cleanReason): array {
            /** @var User $lockedUser */
            $lockedUser = User::query()->whereKey($contributor->getKey())->lockForUpdate()->firstOrFail();

            $currentTotal = (int) CivicPointTransaction::query()
                ->where('user_id', $lockedUser->getKey())
                ->sum('points');

            if ($currentTotal + $pointsDelta < 0) {
                throw new CivicRewardsException(__('civic_rewards.errors.negative_balance_forbidden'), 422);
            }

            $now = Carbon::now();
            $reference = 'adj-'.now()->format('YmdHis').'-'.$lockedUser->getKey();

            $transaction = CivicPointTransaction::create([
                'user_id' => $lockedUser->getKey(),
                'contribution_type' => CivicContributionType::AdminAdjustment,
                'contribution_reference' => $reference,
                'active_award_lock_key' => null,
                'points' => $pointsDelta,
                'transaction_type' => CivicTransactionType::Adjustment,
                'status' => 'active',
                'award_reason' => 'civic_rewards.reasons.admin_adjustment',
                'administrator_note' => $cleanReason,
                'administrator_id' => $admin->getKey(),
                'created_at' => $now,
            ]);

            $newlyAwardedBadges = $this->badges->syncForUser($lockedUser, $pointsDelta < 0 ? $cleanReason : null);

            AdminAuditEvent::create([
                'actor_id' => $admin->getKey(),
                'report_id' => null,
                'action' => 'civic_points.adjusted',
                'subject_type' => 'civic_contribution',
                'subject_id' => (string) $transaction->getKey(),
                'subject_reference' => $transaction->uuid,
                'previous_state' => ['points' => $currentTotal],
                'new_state' => ['points' => $currentTotal + $pointsDelta],
                'reason' => $cleanReason,
                'created_at' => $now,
            ]);

            return [
                'contributor' => $lockedUser,
                'transaction' => $transaction,
                'awarded_badges' => $newlyAwardedBadges,
            ];
        });

        $this->leaderboard->invalidateCache();

        if ($pointsDelta > 0) {
            $this->dispatchAwardNotifications(
                contributor: $result['contributor'],
                transaction: $result['transaction'],
            );
        } else {
            $this->sendUniqueDatabaseNotification(
                $result['contributor'],
                new CivicPointReversedNotification(
                    pointsDelta: $pointsDelta,
                    eventKey: 'adjustment:'.$result['transaction']->uuid,
                    kind: 'point_adjusted',
                ),
                'adjustment:'.$result['transaction']->uuid
            );
        }

        return $result['transaction'];
    }

    private function upsertApproval(
        ?CivicContributionApproval $existing,
        int $userId,
        CivicContributionType $type,
        string $reference,
        ?int $adminId,
        string $reason,
        Carbon $now
    ): CivicContributionApproval {
        if ($existing === null) {
            return CivicContributionApproval::create([
                'user_id' => $userId,
                'contribution_type' => $type,
                'contribution_reference' => $reference,
                'approval_status' => 'approved',
                'approved_by' => $adminId,
                'approved_at' => $now,
                'decision_reason' => $reason,
                'reapproval_blocked' => false,
            ]);
        }

        $existing->forceFill([
            'approval_status' => 'approved',
            'approved_by' => $adminId,
            'approved_at' => $now,
            'decision_reason' => $reason,
            'invalidated_by' => null,
            'invalidated_at' => null,
            'invalidation_reason' => null,
            'reapproval_blocked' => false,
        ])->save();

        return $existing;
    }

    private function createAwardTransaction(
        User $user,
        CivicContributionType $type,
        string $reference,
        int $points,
        ?User $admin,
        string $reason,
        Carbon $now
    ): CivicPointTransaction {
        $lockKey = CivicPointTransaction::awardLockKeyFor($type, $reference);

        if (CivicPointTransaction::query()->where('active_award_lock_key', $lockKey)->exists()) {
            throw new CivicRewardsException(__('civic_rewards.errors.contribution_already_awarded'), 409);
        }

        $awardReasonKey = $type === CivicContributionType::ApprovedFollowUp
            ? 'civic_rewards.reasons.approved_follow_up'
            : 'civic_rewards.reasons.approved_article';

        return CivicPointTransaction::create([
            'user_id' => $user->getKey(),
            'contribution_type' => $type,
            'contribution_reference' => $reference,
            'active_award_lock_key' => $lockKey,
            'points' => $points,
            'transaction_type' => CivicTransactionType::Award,
            'status' => 'active',
            'award_reason' => $awardReasonKey,
            'administrator_note' => $reason,
            'administrator_id' => $admin?->getKey(),
            'created_at' => $now,
        ]);
    }

    private function reverseActiveAwardTransaction(
        User $user,
        CivicContributionType $type,
        string $reference,
        ?User $admin,
        string $reason,
        Carbon $now
    ): ?CivicPointTransaction {
        $lockKey = CivicPointTransaction::awardLockKeyFor($type, $reference);

        /** @var ?CivicPointTransaction $activeAward */
        $activeAward = CivicPointTransaction::query()
            ->where('active_award_lock_key', $lockKey)
            ->where('user_id', $user->getKey())
            ->lockForUpdate()
            ->first();

        if ($activeAward === null) {
            return null;
        }

        $activeAward->forceFill([
            'active_award_lock_key' => null,
            'status' => 'reversed',
        ])->save();

        return CivicPointTransaction::create([
            'user_id' => $user->getKey(),
            'contribution_type' => $type,
            'contribution_reference' => $reference,
            'active_award_lock_key' => null,
            'points' => -1 * abs($activeAward->points),
            'transaction_type' => CivicTransactionType::Reversal,
            'status' => 'reversed',
            'reversed_transaction_id' => $activeAward->getKey(),
            'award_reason' => 'civic_rewards.reasons.reward_reversed',
            'administrator_note' => $reason,
            'administrator_id' => $admin?->getKey(),
            'created_at' => $now,
        ]);
    }

    private function dispatchAwardNotifications(User $contributor, CivicPointTransaction $transaction): void
    {
        $pointEventKey = 'award:'.$transaction->contribution_type->value.':'.$transaction->contribution_reference.':'.$transaction->uuid;
        $this->sendUniqueDatabaseNotification(
            $contributor,
            new CivicPointsEarnedNotification(
                points: $transaction->points,
                contributionType: $transaction->contribution_type->value,
                eventKey: $pointEventKey,
            ),
            $pointEventKey
        );
    }

    private function sendUniqueDatabaseNotification(User $user, Notification $notification, string $eventKey): void
    {
        $alreadySent = $user->notifications()
            ->latest('created_at')
            ->limit(100)
            ->get(['data'])
            ->contains(fn ($row): bool => ($row->data['event_key'] ?? null) === $eventKey);

        if (! $alreadySent) {
            $user->notify($notification);
        }
    }

    private function assertAdmin(User $user): void
    {
        if (! $user->isAdmin()) {
            throw new CivicRewardsException(__('civic_rewards.errors.admin_required'), 403);
        }
    }

    private function normalizeReason(string $reason, string $errorKey): string
    {
        $clean = trim(preg_replace('/\s+/u', ' ', strip_tags($reason)) ?? '');
        if (mb_strlen($clean) < 10) {
            throw new CivicRewardsException(__($errorKey), 422);
        }

        return mb_substr($clean, 0, 1000);
    }
}
