<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\CivicRewardsException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CivicRewards\ContributionHistoryFilterRequest;
use App\Http\Requests\CivicRewards\UpdateLeaderboardPreferenceRequest;
use App\Models\CivicPointTransaction;
use App\Models\LeaderboardPreference;
use App\Services\CivicRewards\BadgeEvaluationService;
use App\Services\CivicRewards\LeaderboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CivicRewardsController extends Controller
{
    public function myContributions(
        ContributionHistoryFilterRequest $request,
        BadgeEvaluationService $badges,
        LeaderboardService $leaderboard,
    ): JsonResponse {
        Gate::authorize('viewOwn', CivicPointTransaction::class);

        $user = $request->user();
        $validated = $request->validated();

        $summary = $badges->profileSummary($user);
        $preference = $leaderboard->userSummary($user);

        $transactionsQuery = CivicPointTransaction::query()
            ->where('user_id', $user->getKey())
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (! empty($validated['contribution_type'])) {
            $transactionsQuery->where('contribution_type', $validated['contribution_type']);
        }
        if (! empty($validated['transaction_type'])) {
            $transactionsQuery->where('transaction_type', $validated['transaction_type']);
        }
        if (! empty($validated['status'])) {
            $transactionsQuery->where('status', $validated['status']);
        }
        if (! empty($validated['from_date'])) {
            $transactionsQuery->whereDate('created_at', '>=', $validated['from_date']);
        }
        if (! empty($validated['to_date'])) {
            $transactionsQuery->whereDate('created_at', '<=', $validated['to_date']);
        }

        $transactions = $transactionsQuery->paginate(12);

        return response()->json([
            'data' => [
                'points_total' => $summary['metrics']['civic_points'],
                'approved_follow_ups_count' => $summary['metrics']['approved_follow_ups'],
                'approved_articles_count' => $summary['metrics']['approved_articles'],
                'approved_contributions_count' => $summary['metrics']['approved_contributions'],
                'earned_badges' => array_map(static fn (array $item): array => [
                    'code' => $item['badge']->code,
                    'icon_key' => $item['badge']->icon_key,
                    'color_token' => $item['badge']->color_token,
                    'name_en' => $item['badge']->name_en,
                    'name_bn' => $item['badge']->name_bn,
                    'earned_at' => $item['earned_at']?->toISOString(),
                ], $summary['earned']),
                'next_badge' => $summary['next_achievement'] === null ? null : [
                    'code' => $summary['next_achievement']['badge']->code,
                    'current' => $summary['next_achievement']['current'],
                    'threshold' => $summary['next_achievement']['threshold'],
                    'percent' => $summary['next_achievement']['percent'],
                ],
                'leaderboard_preference' => $preference,
                'transactions' => $transactions->getCollection()->map(static fn (CivicPointTransaction $tx): array => [
                    'uuid' => $tx->uuid,
                    'contribution_type' => $tx->contribution_type->value,
                    'transaction_type' => $tx->transaction_type->value,
                    'status' => $tx->status,
                    'points' => $tx->points,
                    'award_reason' => $tx->award_reason,
                    'created_at' => $tx->created_at?->toISOString(),
                ])->values(),
            ],
            'meta' => [
                'current_page' => $transactions->currentPage(),
                'last_page' => $transactions->lastPage(),
                'per_page' => $transactions->perPage(),
                'total' => $transactions->total(),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function updatePreferences(
        UpdateLeaderboardPreferenceRequest $request,
        LeaderboardService $leaderboard,
    ): JsonResponse {
        $user = $request->user();
        Gate::authorize('updateOwn', [LeaderboardPreference::class, $user->leaderboardPreference]);

        $validated = $request->validated();

        try {
            $preference = $leaderboard->updatePreference(
                user: $user,
                isPublic: (bool) $validated['is_public'],
                displayName: $validated['public_display_name'] ?? null,
            );
        } catch (CivicRewardsException $exception) {
            $status = $exception->getCode() >= 400 ? $exception->getCode() : 422;

            return response()->json(['message' => $exception->getMessage()], $status);
        }

        return response()->json([
            'message' => $preference->is_public
                ? __('civic_rewards.flash.leaderboard_opted_in')
                : __('civic_rewards.flash.leaderboard_opted_out'),
            'data' => $leaderboard->userSummary($user->fresh()),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function publicLeaderboard(Request $request, LeaderboardService $leaderboard): JsonResponse
    {
        $page = max(1, (int) $request->query('page', 1));
        $perPage = (int) config('civic_rewards.leaderboard.per_page', 15);
        $paginator = $leaderboard->publicLeaderboard($page, $perPage);

        return response()->json([
            'data' => $paginator->getCollection()->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }
}
