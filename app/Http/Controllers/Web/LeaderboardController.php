<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\CivicRewards\LeaderboardService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LeaderboardController extends Controller
{
    public function index(Request $request, LeaderboardService $leaderboard): View
    {
        $page = max(1, (int) $request->query('page', 1));
        $perPage = (int) config('civic_rewards.leaderboard.per_page', 15);
        $leaders = $leaderboard->publicLeaderboard($page, $perPage);

        $ownSummary = null;
        if ($request->user() !== null && ! $request->user()->isAdmin()) {
            $ownSummary = $leaderboard->userSummary($request->user());
        }

        return view('civic.leaderboard', [
            'leaders' => $leaders,
            'ownSummary' => $ownSummary,
            'followUpPoints' => (int) config('civic_rewards.points.approved_follow_up', 10),
            'articlePoints' => (int) config('civic_rewards.points.approved_article', 25),
        ]);
    }
}
