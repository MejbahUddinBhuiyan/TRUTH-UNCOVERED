<?php

namespace App\Services\CivicRewards;

use App\Exceptions\CivicRewardsException;
use App\Models\CivicPointTransaction;
use App\Models\LeaderboardPreference;
use App\Models\User;
use App\Models\UserBadge;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as ConcretePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class LeaderboardService
{
    private const CACHE_VERSION_KEY = 'civic_rewards:leaderboard:version';

    public function __construct(
        private readonly BadgeEvaluationService $badges,
    ) {}

    /**
     * Public opt-in leaderboard with deterministic shared competition ranking (1, 2, 2, 4).
     * Never exposes private emails, account IDs, private contributions, or non-consenting users.
     */
    public function publicLeaderboard(int $page = 1, int $perPage = 15): LengthAwarePaginator
    {
        $this->badges->ensureCatalogSeeded();
        $page = max(1, $page);
        $perPage = max(1, min(50, $perPage));
        $version = (int) Cache::get(self::CACHE_VERSION_KEY, 1);
        $ttl = (int) config('civic_rewards.leaderboard.cache_ttl_seconds', 180);
        $cacheKey = sprintf('civic_rewards:leaderboard:v%d:p%d:n%d', $version, $page, $perPage);

        return Cache::remember($cacheKey, $ttl, function () use ($page, $perPage): ConcretePaginator {
            $baseQuery = DB::table('leaderboard_preferences as lp')
                ->join('users as u', 'u.id', '=', 'lp.user_id')
                ->join('civic_point_transactions as cpt', 'cpt.user_id', '=', 'u.id')
                ->where('lp.is_public', true)
                ->where('u.is_admin', false)
                ->groupBy('u.id', 'lp.public_display_name', 'u.name', 'u.created_at')
                ->havingRaw('SUM(cpt.points) > 0');

            $total = DB::query()->fromSub(
                (clone $baseQuery)->selectRaw('u.id'),
                'eligible_leaders'
            )->count();

            $rows = (clone $baseQuery)
                ->selectRaw('u.id as user_id, COALESCE(NULLIF(TRIM(lp.public_display_name), \'\'), u.name) as display_name, SUM(cpt.points) as total_points, MAX(cpt.created_at) as last_earned_at')
                ->orderByDesc('total_points')
                ->orderBy('last_earned_at')
                ->orderBy('u.id')
                ->forPage($page, $perPage)
                ->get();

            $userIds = $rows->pluck('user_id')->map(fn ($id): int => (int) $id)->all();
            $badgeCounts = $userIds === []
                ? collect()
                : UserBadge::query()
                    ->active()
                    ->whereIn('user_id', $userIds)
                    ->selectRaw('user_id, COUNT(*) as badge_count')
                    ->groupBy('user_id')
                    ->pluck('badge_count', 'user_id');

            $highestBadges = $userIds === []
                ? collect()
                : UserBadge::query()
                    ->active()
                    ->with('badge')
                    ->whereIn('user_id', $userIds)
                    ->get()
                    ->groupBy('user_id')
                    ->map(fn ($items) => $items->sortByDesc(fn (UserBadge $ub): int => (int) ($ub->badge?->sort_order ?? 0))->first()?->badge);

            $items = $rows->map(function ($row) use ($badgeCounts, $highestBadges): array {
                $points = (int) $row->total_points;
                $rank = $this->competitionRankForScore($points);
                $topBadge = $highestBadges->get($row->user_id);

                return [
                    'rank' => $rank,
                    'display_name' => (string) $row->display_name,
                    'total_points' => $points,
                    'badge_count' => (int) ($badgeCounts->get($row->user_id, 0)),
                    'highest_badge' => $topBadge === null ? null : [
                        'code' => $topBadge->code,
                        'icon_key' => $topBadge->icon_key,
                        'color_token' => $topBadge->color_token,
                        'name_en' => $topBadge->name_en,
                        'name_bn' => $topBadge->name_bn,
                    ],
                ];
            });

            return new ConcretePaginator(
                items: $items,
                total: $total,
                perPage: $perPage,
                currentPage: $page,
                options: ['path' => request()->url(), 'query' => request()->query()]
            );
        });
    }

    /**
     * Compute deterministic competition rank for a single score across all public eligible citizens.
     */
    public function competitionRankForScore(int $points): int
    {
        if ($points <= 0) {
            return 0;
        }

        $strictlyHigher = DB::query()->fromSub(
            DB::table('leaderboard_preferences as lp')
                ->join('users as u', 'u.id', '=', 'lp.user_id')
                ->join('civic_point_transactions as cpt', 'cpt.user_id', '=', 'u.id')
                ->where('lp.is_public', true)
                ->where('u.is_admin', false)
                ->groupBy('u.id')
                ->havingRaw('SUM(cpt.points) > ?', [$points])
                ->selectRaw('u.id'),
            'strictly_higher_scores'
        )->count();

        return $strictlyHigher + 1;
    }

    /**
     * Return privacy-safe preference and own-rank summary for an authenticated citizen.
     *
     * @return array{is_public: bool, public_display_name: ?string, consent_recorded_at: ?string, rank: ?int, total_points: int}
     */
    public function userSummary(User $user): array
    {
        $preference = $user->leaderboardPreference;
        $isPublic = (bool) ($preference?->is_public ?? false);
        $totalPoints = (int) CivicPointTransaction::query()
            ->where('user_id', $user->getKey())
            ->sum('points');

        $rank = null;
        if ($isPublic && ! $user->isAdmin() && $totalPoints > 0) {
            $rank = $this->competitionRankForScore($totalPoints);
        }

        return [
            'is_public' => $isPublic,
            'public_display_name' => $preference?->public_display_name,
            'consent_recorded_at' => $preference?->consent_recorded_at?->toISOString(),
            'rank' => $rank,
            'total_points' => $totalPoints,
        ];
    }

    /**
     * Persist opt-in / opt-out leaderboard consent cleanly without deleting points or badges.
     */
    public function updatePreference(User $user, bool $isPublic, ?string $displayName): LeaderboardPreference
    {
        if ($user->isAdmin() && $isPublic) {
            throw new CivicRewardsException(__('civic_rewards.errors.admin_leaderboard_forbidden'), 422);
        }

        $sanitizedName = $displayName === null
            ? null
            : trim(preg_replace('/\s+/u', ' ', strip_tags($displayName)) ?? '');

        if ($sanitizedName === '') {
            $sanitizedName = null;
        }

        if ($isPublic && $sanitizedName !== null && filter_var($sanitizedName, FILTER_VALIDATE_EMAIL)) {
            throw new CivicRewardsException(__('civic_rewards.errors.display_name_cannot_be_email'), 422);
        }

        if ($isPublic && $sanitizedName === null) {
            throw new CivicRewardsException(__('civic_rewards.errors.display_name_required_for_opt_in'), 422);
        }

        $preference = LeaderboardPreference::query()->updateOrCreate(
            ['user_id' => $user->getKey()],
            [
                'is_public' => $isPublic,
                'public_display_name' => $sanitizedName,
                'consent_recorded_at' => Carbon::now(),
            ]
        );

        $this->invalidateCache();

        return $preference;
    }

    public function invalidateCache(): void
    {
        $next = ((int) Cache::get(self::CACHE_VERSION_KEY, 1)) + 1;
        Cache::forever(self::CACHE_VERSION_KEY, $next);
    }
}
