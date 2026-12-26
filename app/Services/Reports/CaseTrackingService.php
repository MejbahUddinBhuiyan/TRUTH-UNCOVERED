<?php

namespace App\Services\Reports;

use App\Enums\CaseStage;
use App\Enums\ReportStatus;
use App\Models\AdminAuditEvent;
use App\Models\Report;
use App\Models\User;
use App\Services\AdminReportLifecycleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Explicit private projections: audit records are never serialized to citizens. */
class CaseTrackingService
{
    public function __construct(private readonly AdminReportLifecycleService $lifecycle) {}

    /** @return array<string, mixed> */
    public function project(Report $report, User $viewer): array
    {
        $ability = $viewer->isAdmin() ? 'reviewCase' : 'viewCase';
        Gate::forUser($viewer)->authorize($ability, $report);

        // The same parent lock used by writes gives a consistent combined view.
        return DB::transaction(function () use ($report, $viewer, $ability): array {
            $current = Report::query()->whereKey($report->getKey())->lockForUpdate()->firstOrFail();
            Gate::forUser($viewer)->authorize($ability, $current);
            $admin = $viewer->isAdmin();
            $timeline = [];
            $times = array_filter([$current->submitted_at?->toISOString(), $current->updated_at?->toISOString()]);

            if ($current->submitted_at !== null) {
                $timeline[] = [
                    'id' => 'submission:'.$current->uuid,
                    'type' => 'submission',
                    'occurred_at' => $current->submitted_at->toISOString(),
                    'case_stage' => CaseStage::Received->value,
                    '_rank' => 0, '_sequence' => 0,
                ];
            }

            $events = AdminAuditEvent::query()->where('report_id', $current->getKey())
                ->where('action', 'case.stage_changed')
                ->when($admin, fn ($query) => $query->with('actor'))
                ->orderBy('created_at')->orderBy('id')->get();
            $linkedHistoryIds = [];
            foreach ($events as $event) {
                $previous = CaseStage::tryFrom((string) ($event->previous_state['case_stage'] ?? ''));
                $next = CaseStage::tryFrom((string) ($event->new_state['case_stage'] ?? ''));
                if ($previous === null || $next === null || $event->created_at === null) {
                    continue;
                }
                if (is_int($event->new_state['status_history_id'] ?? null)) {
                    $linkedHistoryIds[$event->new_state['status_history_id']] = true;
                }
                $entry = [
                    'id' => 'case-stage:'.$event->getKey(),
                    'type' => 'case_stage_changed',
                    'occurred_at' => $event->created_at->toISOString(),
                    'previous_stage' => $previous->value,
                    'case_stage' => $next->value,
                    'explanation' => (string) ($event->new_state['explanation'] ?? ''),
                    '_rank' => 1, '_sequence' => $event->getKey(),
                ];
                if ($admin) {
                    $entry['private_notes'] = $event->reason;
                    $entry['administrator'] = $event->actor === null ? null : [
                        'id' => $event->actor->getKey(), 'name' => $event->actor->name,
                    ];
                }
                $timeline[] = $entry;
                $times[] = $entry['occurred_at'];
            }

            // Existing real verification/action/closure history remains useful.
            // Project it without inserting retrospective events. New workflow
            // rows already linked to case audits are represented only once.
            $histories = $current->statusHistories()
                ->whereIn('to_status', [ReportStatus::Verified->value, ReportStatus::ActionTaken->value, ReportStatus::Closed->value])
                ->when($admin, fn ($query) => $query->with('actor'))->get();
            foreach ($histories as $history) {
                if (isset($linkedHistoryIds[$history->getKey()]) || $history->from_status === null || $history->created_at === null) {
                    continue;
                }
                $previous = CaseStage::fromReportStatus($history->from_status);
                $next = CaseStage::fromReportStatus($history->to_status);
                if ($previous === null || $next === null || $previous === $next) {
                    continue;
                }
                $entry = [
                    'id' => 'workflow-stage:'.$history->getKey(),
                    'type' => 'case_stage_changed',
                    'occurred_at' => $history->created_at->toISOString(),
                    'previous_stage' => $previous->value,
                    'case_stage' => $next->value,
                    'explanation' => (string) $history->note,
                    '_rank' => 1, '_sequence' => $history->getKey(),
                ];
                if ($admin) {
                    $entry['private_notes'] = null;
                    $entry['administrator'] = $history->actor === null ? null : [
                        'id' => $history->actor->getKey(), 'name' => $history->actor->name,
                    ];
                }
                $timeline[] = $entry;
                $times[] = $entry['occurred_at'];
            }

            $followUps = [];
            foreach ($current->followUps()->when($admin, fn ($query) => $query->with('user'))->get() as $followUp) {
                $item = [
                    'uuid' => $followUp->uuid,
                    'content' => $followUp->content,
                    'submitted_at' => $followUp->submitted_at->toISOString(),
                ];
                if ($admin) {
                    $item['citizen'] = $followUp->user === null ? null : [
                        'id' => $followUp->user->getKey(), 'name' => $followUp->user->name,
                    ];
                    $item['approval_status'] = $followUp->approval_status ?? 'pending';
                    $item['useful_approved_at'] = $followUp->useful_approved_at?->toISOString();
                    $item['approval_reason'] = $followUp->approval_reason;
                }
                $followUps[] = $item;
                $timeline[] = [
                    'id' => 'follow-up:'.$followUp->uuid,
                    'type' => 'follow_up',
                    'occurred_at' => $item['submitted_at'],
                    'follow_up_id' => $followUp->uuid,
                    'content' => $followUp->content,
                    ...($admin ? ['citizen' => $item['citizen']] : []),
                    '_rank' => 2, '_sequence' => $followUp->getKey(),
                ];
                $times[] = $item['submitted_at'];
            }

            usort($timeline, fn (array $left, array $right): int => [$left['occurred_at'], $left['_rank'], $left['_sequence'], $left['id']]
                <=> [$right['occurred_at'], $right['_rank'], $right['_sequence'], $right['id']]);
            foreach ($timeline as &$entry) {
                unset($entry['_rank'], $entry['_sequence']);
            }
            unset($entry);
            sort($times, SORT_STRING);

            $data = [
                'report_uuid' => $current->uuid,
                'reference' => $current->reference,
                'report_status' => $current->status->value,
                'case_stage' => $current->effectiveCaseStage()?->value,
                'submitted_at' => $current->submitted_at?->toISOString(),
                'last_updated_at' => $times === [] ? null : end($times),
                'can_submit_follow_up' => ! $admin && $current->submitted_at !== null
                    && filled($current->reference)
                    && ! in_array($current->status, [ReportStatus::Closed, ReportStatus::Rejected], true)
                    && $current->effectiveCaseStage() !== CaseStage::Closed,
                'follow_ups' => $followUps,
                'timeline' => $timeline,
            ];
            if ($admin) {
                $data['case_revision'] = $this->lifecycle->caseRevision($current);
                $data['allowed_case_stages'] = array_map(fn (CaseStage $stage) => $stage->value,
                    $this->lifecycle->availableCaseTransitions($current));
            }

            return $data;
        }, 3);
    }
}
