<?php

namespace App\Http\Controllers\Web;

use App\Exceptions\CivicRewardsException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CivicRewards\ContributionHistoryFilterRequest;
use App\Http\Requests\CivicRewards\UpdateLeaderboardPreferenceRequest;
use App\Models\CivicPointTransaction;
use App\Models\LeaderboardPreference;
use App\Services\CivicRewards\BadgeEvaluationService;
use App\Services\CivicRewards\LeaderboardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CivicContributionsController extends Controller
{
    public function index(
        ContributionHistoryFilterRequest $request,
        BadgeEvaluationService $badges,
        LeaderboardService $leaderboard,
    ): View {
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

        $transactions = $transactionsQuery->paginate(12)->withQueryString();

        $notifications = $user->notifications()
            ->whereIn('data->type', [
                'civic_rewards.points_earned',
                'civic_rewards.badge_earned',
                'civic_rewards.point_reversed',
                'civic_rewards.point_adjusted',
            ])
            ->latest('created_at')
            ->limit(15)
            ->get();

        $unreadCount = $notifications->whereNull('read_at')->count();

        return view('civic.contributions', [
            'summary' => $summary,
            'preference' => $preference,
            'transactions' => $transactions,
            'filters' => $validated,
            'notifications' => $notifications,
            'unreadCount' => $unreadCount,
        ]);
    }

    public function updateLeaderboardPrivacy(
        UpdateLeaderboardPreferenceRequest $request,
        LeaderboardService $leaderboard,
    ): RedirectResponse {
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
            if ($status === 403) {
                abort(403, $exception->getMessage());
            }

            return back()
                ->withInput()
                ->withErrors(['public_display_name' => $exception->getMessage()])
                ->with('error', $exception->getMessage());
        }

        $message = $preference->is_public
            ? __('civic_rewards.flash.leaderboard_opted_in')
            : __('civic_rewards.flash.leaderboard_opted_out');

        return back()->with('status', $message);
    }

    public function markNotificationsRead(Request $request): RedirectResponse
    {
        Gate::authorize('viewOwn', CivicPointTransaction::class);

        $request->user()->unreadNotifications()
            ->whereIn('data->type', [
                'civic_rewards.points_earned',
                'civic_rewards.badge_earned',
                'civic_rewards.point_reversed',
                'civic_rewards.point_adjusted',
            ])
            ->update(['read_at' => now()]);

        return back()->with('status', __('civic_rewards.flash.notifications_read'));
    }
}
