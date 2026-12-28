<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CivicContributionType;
use App\Enums\ReportStatus;
use App\Exceptions\CivicRewardsException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CivicRewards\AdjustCivicPointsRequest;
use App\Http\Requests\CivicRewards\ApproveFollowUpRequest;
use App\Http\Requests\CivicRewards\InvalidateContributionRequest;
use App\Models\Article;
use App\Models\Badge;
use App\Models\CivicContributionApproval;
use App\Models\CivicPointTransaction;
use App\Models\ReportFollowUp;
use App\Models\User;
use App\Models\UserBadge;
use App\Services\CivicRewards\BadgeEvaluationService;
use App\Services\CivicRewards\CivicPointService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CivicContributionAdminController extends Controller
{
    public function index(BadgeEvaluationService $badges): View
    {
        Gate::authorize('manage-civic-rewards');
        $badges->ensureCatalogSeeded();

        $followUps = ReportFollowUp::query()
            ->with(['user:id,name,is_admin', 'report:id,uuid,reference,title,status,deleted_at', 'approvedByAdmin:id,name'])
            ->whereHas('report', fn ($query) => $query->whereNull('deleted_at')->where('status', '!=', ReportStatus::Draft->value))
            ->whereHas('user', fn ($query) => $query->where('is_admin', false))
            ->orderByRaw("CASE WHEN approval_status = 'pending' THEN 0 WHEN approval_status = 'approved' THEN 1 ELSE 2 END")
            ->orderByDesc('submitted_at')
            ->limit(25)
            ->get();

        $approvals = CivicContributionApproval::query()
            ->with(['user:id,name', 'approver:id,name', 'invalidator:id,name'])
            ->orderByDesc('updated_at')
            ->paginate(12, ['*'], 'approvals_page');

        $transactions = CivicPointTransaction::query()
            ->with(['user:id,name', 'administrator:id,name'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        $badgeStats = Badge::query()
            ->orderBy('sort_order')
            ->get()
            ->map(function (Badge $badge): array {
                return [
                    'badge' => $badge,
                    'active_holders' => UserBadge::query()->active()->where('badge_id', $badge->getKey())->count(),
                ];
            });

        $citizens = User::query()
            ->where('is_admin', false)
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'name']);

        $publishedArticles = Article::query()
            ->with(['author:id,name,is_admin', 'category:id,name_en,name_bn'])
            ->where('status', Article::PUBLISHED)
            ->whereHas('author', fn ($query) => $query->where('is_admin', false))
            ->orderByDesc('published_at')
            ->limit(15)
            ->get();

        $articleApprovals = CivicContributionApproval::query()
            ->where('contribution_type', CivicContributionType::ApprovedArticle->value)
            ->whereIn('contribution_reference', $publishedArticles->map->civicContributionReference()->all())
            ->get()
            ->keyBy('contribution_reference');

        $metrics = [
            'pending_follow_ups' => ReportFollowUp::query()
                ->where('approval_status', 'pending')
                ->whereHas('report', fn ($q) => $q->whereNull('deleted_at')->where('status', '!=', ReportStatus::Draft->value))
                ->count(),
            'approved_contributions' => CivicContributionApproval::query()->where('approval_status', 'approved')->count(),
            'reversed_rewards' => CivicContributionApproval::query()->where('approval_status', 'invalidated')->count(),
            'active_points_circulation' => (int) CivicPointTransaction::query()->sum('points'),
        ];

        return view('admin.civic.index', [
            'followUps' => $followUps,
            'publishedArticles' => $publishedArticles,
            'articleApprovals' => $articleApprovals,
            'approvals' => $approvals,
            'transactions' => $transactions,
            'badgeStats' => $badgeStats,
            'citizens' => $citizens,
            'metrics' => $metrics,
        ]);
    }

    public function approveFollowUp(
        ApproveFollowUpRequest $request,
        ReportFollowUp $followUp,
        CivicPointService $civicPoints,
    ): RedirectResponse|JsonResponse {
        Gate::authorize('manage-civic-rewards');

        try {
            $result = $civicPoints->approveAndAwardFollowUp(
                followUp: $followUp,
                admin: $request->user(),
                reason: $request->validated('reason'),
            );
        } catch (CivicRewardsException $exception) {
            return $this->errorResponse($request, $exception);
        }

        $message = __('civic_rewards.admin.flash_follow_up_approved', [
            'points' => $result['transaction']->points,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'points_awarded' => $result['transaction']->points,
                'approval_status' => $result['approval']->approval_status,
            ]);
        }

        return back()->with('status', $message);
    }

    public function invalidateFollowUp(
        InvalidateContributionRequest $request,
        ReportFollowUp $followUp,
        CivicPointService $civicPoints,
    ): RedirectResponse|JsonResponse {
        Gate::authorize('manage-civic-rewards');

        try {
            $civicPoints->invalidateFollowUp(
                followUp: $followUp,
                admin: $request->user(),
                reason: $request->validated('reason'),
                blockReapproval: (bool) ($request->validated('block_reapproval') ?? true),
            );
        } catch (CivicRewardsException $exception) {
            return $this->errorResponse($request, $exception);
        }

        $message = __('civic_rewards.admin.flash_follow_up_invalidated');

        if ($request->expectsJson()) {
            return response()->json(['message' => $message]);
        }

        return back()->with('status', $message);
    }

    public function approveArticle(
        ApproveFollowUpRequest $request,
        Article $article,
        CivicPointService $civicPoints,
    ): RedirectResponse|JsonResponse {
        Gate::authorize('manage-civic-rewards');

        try {
            $result = $civicPoints->awardApprovedContribution(
                contribution: $article,
                admin: $request->user(),
                reason: $request->validated('reason'),
            );
        } catch (CivicRewardsException $exception) {
            return $this->errorResponse($request, $exception);
        }

        $message = __('civic_rewards.admin.flash_article_approved', [
            'points' => $result['transaction']->points,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'points_awarded' => $result['transaction']->points,
                'approval_status' => $result['approval']->approval_status,
            ]);
        }

        return back()->with('status', $message);
    }

    public function invalidateContribution(
        InvalidateContributionRequest $request,
        CivicContributionApproval $approval,
        CivicPointService $civicPoints,
    ): RedirectResponse|JsonResponse {
        Gate::authorize('manage-civic-rewards');

        try {
            $result = $civicPoints->invalidateContribution(
                approval: $approval,
                admin: $request->user(),
                reason: $request->validated('reason'),
                blockReapproval: (bool) ($request->validated('block_reapproval') ?? true),
            );
        } catch (CivicRewardsException $exception) {
            return $this->errorResponse($request, $exception);
        }

        $message = __('civic_rewards.admin.flash_contribution_reversed', [
            'points' => abs($result['reversal']->points),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'points_reversed' => abs($result['reversal']->points),
            ]);
        }

        return back()->with('status', $message);
    }

    public function adjustPoints(
        AdjustCivicPointsRequest $request,
        CivicPointService $civicPoints,
    ): RedirectResponse|JsonResponse {
        Gate::authorize('manage-civic-rewards');

        $validated = $request->validated();
        $contributor = User::query()->findOrFail((int) $validated['user_id']);

        try {
            $transaction = $civicPoints->adminAdjustment(
                contributor: $contributor,
                pointsDelta: (int) $validated['points_delta'],
                admin: $request->user(),
                reason: $validated['reason'],
            );
        } catch (CivicRewardsException $exception) {
            return $this->errorResponse($request, $exception);
        }

        $message = __('civic_rewards.admin.flash_points_adjusted', [
            'delta' => $transaction->points > 0 ? '+'.$transaction->points : (string) $transaction->points,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'points_delta' => $transaction->points,
                'transaction_uuid' => $transaction->uuid,
            ]);
        }

        return back()->with('status', $message);
    }

    private function errorResponse(
        ApproveFollowUpRequest|InvalidateContributionRequest|AdjustCivicPointsRequest $request,
        CivicRewardsException $exception,
    ): RedirectResponse|JsonResponse {
        $status = $exception->getCode() >= 400 ? $exception->getCode() : 422;

        if ($request->expectsJson()) {
            return response()->json(['message' => $exception->getMessage()], $status);
        }

        if ($status === 403) {
            abort(403, $exception->getMessage());
        }

        return back()
            ->withInput()
            ->withErrors(['civic_rewards' => $exception->getMessage()])
            ->with('error', $exception->getMessage());
    }
}
