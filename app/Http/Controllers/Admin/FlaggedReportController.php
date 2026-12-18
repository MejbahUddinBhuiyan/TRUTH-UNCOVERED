<?php

namespace App\Http\Controllers\Admin;

use App\Enums\FlagReason;
use App\Enums\FlagReviewStatus;
use App\Enums\ModerationAction;
use App\Enums\ModerationPriority;
use App\Enums\ModerationStatus;
use App\Enums\ReportCategory;
use App\Exceptions\ModerationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ModerateReportRequest;
use App\Http\Requests\Admin\ModerationQueueFilterRequest;
use App\Models\ModerationCase;
use App\Models\ReportFlag;
use App\Models\User;
use App\Services\Moderation\ModerationDecisionService;
use App\Services\Moderation\RepeatOffenderService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class FlaggedReportController extends Controller
{
    public function __construct(
        private readonly ModerationDecisionService $decisionService,
        private readonly RepeatOffenderService $offenderService
    ) {}

    public function queue(ModerationQueueFilterRequest $request): View
    {
        Gate::authorize('viewAny', ModerationCase::class);

        $filters = $request->validated();

        $query = ModerationCase::query()
            ->with([
                'report:id,uuid,reference,title,category,status,moderation_visibility',
                'assignedAdmin:id,name',
                'flags:id,moderation_case_id,reason',
            ]);

        if (! empty($filters['search'])) {
            $pattern = '%'.trim($filters['search']).'%';
            $query->whereHas('report', function (Builder $q) use ($pattern): void {
                $q->where('reference', 'like', $pattern)
                    ->orWhere('title', 'like', $pattern);
            });
        }

        if (! empty($filters['category'])) {
            $query->whereHas('report', fn (Builder $q) => $q->where('category', $filters['category']));
        }

        if (! empty($filters['reason'])) {
            $query->whereHas('flags', fn (Builder $q) => $q->where('reason', $filters['reason']));
        }

        foreach (['priority', 'status'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (! empty($filters['from'])) {
            $query->whereDate('queued_at', '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->whereDate('queued_at', '<=', $filters['to']);
        }

        if (! empty($filters['min_flags'])) {
            $query->where('eligible_flag_count', '>=', (int) $filters['min_flags']);
        }

        $sort = $filters['sort'] ?? 'priority';
        match ($sort) {
            'newest' => $query->orderByDesc('queued_at')->orderByDesc('id'),
            'oldest' => $query->orderBy('queued_at')->orderBy('id'),
            'most_flagged' => $query->orderByDesc('eligible_flag_count')->orderByDesc('queued_at'),
            default => $query
                ->orderByRaw("CASE status WHEN 'pending_review' THEN 1 WHEN 'under_review' THEN 2 WHEN 'resolved' THEN 3 ELSE 4 END")
                ->orderByRaw("CASE priority WHEN 'urgent' THEN 1 WHEN 'high' THEN 2 ELSE 3 END")
                ->orderByDesc('eligible_flag_count')
                ->orderBy('queued_at'),
        };

        $cases = $query->paginate(15)->withQueryString();

        return view('admin.moderation.queue', [
            'cases' => $cases,
            'filters' => $filters,
            'categories' => ReportCategory::cases(),
            'reasons' => FlagReason::cases(),
            'priorities' => ModerationPriority::cases(),
            'statuses' => ModerationStatus::cases(),
        ]);
    }

    public function show(ModerationCase $moderationCase): View
    {
        Gate::authorize('view', $moderationCase);

        $moderationCase->load([
            'report.user:id,name',
            'report.institution:id,name',
            'report.publicSummary',
            'report.evidenceItems:id,report_id',
            'report.statusHistories',
            'assignedAdmin:id,name',
            'flags.flagger:id,name',
            'decisions.administrator:id,name',
            'userActions.administrator:id,name',
        ]);

        $report = $moderationCase->report;
        $flags = $moderationCase->flags;

        $reasonDistribution = collect(FlagReason::cases())
            ->map(function (FlagReason $reason) use ($flags): array {
                $count = $flags->where('reason', $reason)->count();

                return [
                    'reason' => $reason,
                    'count' => $count,
                ];
            })
            ->filter(fn (array $row) => $row['count'] > 0)
            ->sortByDesc('count')
            ->values();

        // Non-punitive coordinated flagging review signals.
        $burstWindow = $flags->count() >= 3
            && $flags->max('created_at')?->diffInMinutes($flags->min('created_at')) <= 30;

        $flaggerIds = $flags->pluck('flagged_by_user_id')->unique()->all();
        $priorDismissedByFlaggers = empty($flaggerIds)
            ? 0
            : ReportFlag::query()
                ->whereIn('flagged_by_user_id', $flaggerIds)
                ->where('review_status', FlagReviewStatus::Dismissed->value)
                ->count();

        $authorViolationCount = $report->user
            ? $this->offenderService->confirmedViolationCount($report->user)
            : 0;

        $timeline = $this->buildTimeline($moderationCase);

        return view('admin.moderation.show', [
            'case' => $moderationCase,
            'report' => $report,
            'flags' => $flags,
            'reasonDistribution' => $reasonDistribution,
            'maxReasonCount' => max(1, (int) $reasonDistribution->max('count')),
            'signals' => [
                'burst_flagging' => $burstWindow,
                'prior_dismissed_flags' => $priorDismissedByFlaggers,
            ],
            'authorViolationCount' => $authorViolationCount,
            'timeline' => $timeline,
        ]);
    }

    public function startReview(Request $request, ModerationCase $moderationCase): RedirectResponse
    {
        Gate::authorize('decide', $moderationCase);

        $validated = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $this->decisionService->startReview(
                $moderationCase,
                $request->user(),
                (int) $validated['version']
            );
        } catch (ModerationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.moderation.cases.show', $moderationCase)
            ->with('status', __('moderation.messages.review_started'));
    }

    public function decide(ModerateReportRequest $request, ModerationCase $moderationCase): RedirectResponse
    {
        Gate::authorize('decide', $moderationCase);

        $data = $request->validated();
        $targetUser = ! empty($data['target_user_id'])
            ? User::find($data['target_user_id'])
            : null;

        try {
            $this->decisionService->decide(
                case: $moderationCase,
                administrator: $request->user(),
                action: ModerationAction::from($data['action']),
                reason: $data['reason'],
                expectedVersion: (int) $data['version'],
                confirmViolation: (bool) ($data['confirm_violation'] ?? false),
                violationScope: $data['violation_scope'] ?? null,
                targetUser: $targetUser
            );
        } catch (ModerationException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.moderation.cases.show', $moderationCase)
            ->with('status', __('moderation.messages.decision_recorded'));
    }

    /**
     * @return list<array{label: string, timestamp: mixed, detail: ?string}>
     */
    private function buildTimeline(ModerationCase $case): array
    {
        $items = [];
        $report = $case->report;

        if ($report->submitted_at) {
            $items[] = [
                'label' => __('moderation.timeline.report_submitted'),
                'timestamp' => $report->submitted_at,
                'detail' => $report->reference,
            ];
        }

        foreach ($case->flags as $flag) {
            $items[] = [
                'label' => __('moderation.timeline.report_flagged'),
                'timestamp' => $flag->created_at,
                'detail' => $flag->reason->label(),
            ];
        }

        $items[] = [
            'label' => __('moderation.timeline.case_queued'),
            'timestamp' => $case->queued_at,
            'detail' => $case->priority->label(),
        ];

        if ($case->reviewed_at) {
            $items[] = [
                'label' => __('moderation.timeline.review_started'),
                'timestamp' => $case->reviewed_at,
                'detail' => $case->assignedAdmin?->name,
            ];
        }

        foreach ($case->decisions as $decision) {
            $items[] = [
                'label' => $decision->action->label(),
                'timestamp' => $decision->created_at,
                'detail' => $decision->decision_reason,
            ];
        }

        foreach ($case->userActions as $userAction) {
            $items[] = [
                'label' => $userAction->action_type->label(),
                'timestamp' => $userAction->created_at,
                'detail' => $userAction->reason,
            ];
        }

        usort($items, fn (array $a, array $b) => ($a['timestamp']?->getTimestamp() ?? 0) <=> ($b['timestamp']?->getTimestamp() ?? 0));

        return $items;
    }
}
