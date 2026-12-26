<?php

namespace App\Services\CivicRewards;

use App\Enums\CivicContributionType;
use App\Models\Badge;
use App\Models\CivicPointTransaction;
use App\Models\User;
use App\Models\UserBadge;
use App\Notifications\CivicRewards\BadgeEarnedNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class BadgeEvaluationService
{
    /**
     * Ensure configured default badges exist in the badges catalog table.
     */
    public function ensureCatalogSeeded(): void
    {
        foreach (config('civic_rewards.badges', []) as $item) {
            $code = $item['code'];
            Badge::query()->firstOrCreate(
                ['code' => $code],
                [
                    'name_en' => __("civic_rewards.badges.{$code}.name", [], 'en'),
                    'name_bn' => __("civic_rewards.badges.{$code}.name", [], 'bn'),
                    'description_en' => __("civic_rewards.badges.{$code}.description", [], 'en'),
                    'description_bn' => __("civic_rewards.badges.{$code}.description", [], 'bn'),
                    'requirement_type' => $item['requirement_type'],
                    'threshold' => (int) $item['threshold'],
                    'icon_key' => $item['icon_key'],
                    'color_token' => $item['color_token'],
                    'is_active' => true,
                    'sort_order' => (int) ($item['sort_order'] ?? 0),
                ]
            );
        }
    }

    /**
     * Compute current user progress metrics strictly from active backend transactions.
     *
     * @return array{approved_contributions: int, approved_follow_ups: int, approved_articles: int, civic_points: int}
     */
    public function metricsForUser(User $user): array
    {
        $activeAwards = CivicPointTransaction::query()
            ->where('user_id', $user->id)
            ->activeAwards()
            ->get(['contribution_type']);

        $followUps = $activeAwards
            ->where('contribution_type', CivicContributionType::ApprovedFollowUp)
            ->count();

        $articles = $activeAwards
            ->where('contribution_type', CivicContributionType::ApprovedArticle)
            ->count();

        $points = max(0, (int) CivicPointTransaction::query()
            ->where('user_id', $user->id)
            ->sum('points'));

        return [
            'approved_contributions' => $followUps + $articles,
            'approved_follow_ups' => $followUps,
            'approved_articles' => $articles,
            'civic_points' => $points,
        ];
    }

    /**
     * Recalculate badge eligibility atomically: awards newly qualified badges once
     * and revokes previously active badges if a reversal drops metrics below threshold.
     *
     * @return list<Badge> Newly awarded badges in this evaluation cycle
     */
    public function syncForUser(User $user, ?string $revocationReason = null): array
    {
        if ($user->isAdmin()) {
            return [];
        }

        $this->ensureCatalogSeeded();

        return DB::transaction(function () use ($user, $revocationReason): array {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $metrics = $this->metricsForUser($lockedUser);
            $badges = Badge::query()->where('is_active', true)->orderBy('sort_order')->get();
            $newlyAwarded = [];

            foreach ($badges as $badge) {
                $currentValue = $metrics[$badge->requirement_type] ?? 0;
                $qualifies = $currentValue >= $badge->threshold;

                $activeRecord = UserBadge::query()
                    ->where('user_id', $lockedUser->id)
                    ->where('badge_id', $badge->id)
                    ->whereNull('revoked_at')
                    ->lockForUpdate()
                    ->first();

                if ($qualifies && $activeRecord === null) {
                    try {
                        UserBadge::create([
                            'user_id' => $lockedUser->id,
                            'badge_id' => $badge->id,
                            'active_lock_badge_key' => UserBadge::activeLockKeyFor($lockedUser->id, $badge->id),
                            'earned_at' => now(),
                        ]);

                        $alreadyNotified = $lockedUser->notifications()
                            ->where('data->type', 'civic_rewards.badge_earned')
                            ->where('data->badge_code', $badge->code)
                            ->exists();

                        if (! $alreadyNotified) {
                            $lockedUser->notify(new BadgeEarnedNotification(
                                badgeCode: $badge->code,
                                nameEn: $badge->name_en,
                                nameBn: $badge->name_bn,
                            ));
                        }

                        $newlyAwarded[] = $badge;
                    } catch (UniqueConstraintViolationException) {
                        // Already awarded concurrently in this active eligibility period.
                    }
                } elseif (! $qualifies && $activeRecord !== null) {
                    $activeRecord->forceFill([
                        'active_lock_badge_key' => null,
                        'revoked_at' => now(),
                        'revocation_reason' => $revocationReason ?? __('civic_rewards.reasons.badge_eligibility_lost'),
                    ])->save();
                }
            }

            return $newlyAwarded;
        }, 3);
    }

    /**
     * Build ordered progress breakdown across all active badges for the citizen profile.
     *
     * @return array{
     *   metrics: array{approved_contributions: int, approved_follow_ups: int, approved_articles: int, civic_points: int},
     *   earned: list<array<string, mixed>>,
     *   locked: list<array<string, mixed>>,
     *   next_achievement: ?array<string, mixed>
     * }
     */
    public function profileSummary(User $user): array
    {
        $this->ensureCatalogSeeded();
        $metrics = $this->metricsForUser($user);

        $badges = Badge::query()->where('is_active', true)->orderBy('sort_order')->get();
        $activeUserBadges = $user->activeUserBadges()->get()->keyBy('badge_id');

        $earned = [];
        $locked = [];

        foreach ($badges as $badge) {
            $current = (int) ($metrics[$badge->requirement_type] ?? 0);
            $threshold = max(1, $badge->threshold);
            $percent = (int) min(100, max(0, round(($current / $threshold) * 100)));
            $userBadge = $activeUserBadges->get($badge->id);

            $card = [
                'badge' => $badge,
                'code' => $badge->code,
                'name' => $badge->localizedName(),
                'description' => $badge->localizedDescription(),
                'requirement' => $badge->localizedRequirement(),
                'icon_key' => $badge->icon_key,
                'color_token' => $badge->color_token,
                'current' => min($current, $threshold),
                'raw_current' => $current,
                'threshold' => $threshold,
                'remaining' => max(0, $threshold - $current),
                'percent' => $userBadge !== null ? 100 : $percent,
                'earned' => $userBadge !== null,
                'earned_at' => $userBadge?->earned_at,
            ];

            if ($card['earned']) {
                $earned[] = $card;
            } else {
                $locked[] = $card;
            }
        }

        // Next relevant achievement: locked badge closest to completion (highest percentage), then lowest remaining.
        $nextAchievement = null;
        if ($locked !== []) {
            $sortedLocked = $locked;
            usort($sortedLocked, fn (array $a, array $b) => $b['percent'] <=> $a['percent'] ?: $a['remaining'] <=> $b['remaining']);
            $nextAchievement = $sortedLocked[0];
        }

        return [
            'metrics' => $metrics,
            'earned' => $earned,
            'locked' => $locked,
            'next_achievement' => $nextAchievement,
        ];
    }
}
