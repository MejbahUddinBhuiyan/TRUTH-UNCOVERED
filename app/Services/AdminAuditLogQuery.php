<?php

namespace App\Services;

use App\Enums\CaseStage;
use App\Enums\ReportStatus;
use App\Enums\TrustStatus;
use App\Models\ImpactStory;
use App\Models\ReportEvidenceRequest;
use App\Models\ReportOrganizationAssignment;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Read existing audit sources without copying or changing their records. */
class AdminAuditLogQuery
{
    public const ACTIONS = [
        'civic_points.follow_up_approved', 'civic_points.follow_up_invalidated',
        'civic_points.contribution_approved', 'civic_points.reward_reversed',
        'civic_points.adjusted',
        'report.review_started', 'report.review_resumed', 'report.needs_info',
        'report.verified', 'report.rejected', 'report.action_taken', 'report.closed',
        'case.stage_changed',
        'evidence.uploaded', 'evidence.previewed', 'evidence.downloaded',
        'evidence.deleted', 'evidence.integrity_checked', 'trust.recalculated',
        'publication.draft_saved', 'publication.authorized', 'publication.authorization_withdrawn',
        'publication.privacy_cleared', 'publication.approved', 'publication.rejected',
        'publication.published', 'publication.revoked', 'publication.hidden',
        'publication.monetary_authorized', 'publication.monetary_revoked',
        // Anonymous Reporting and Verified Citizen Badge (Member-3).
        'citizen_verification.review_started', 'citizen_verification.document_viewed',
        'citizen_verification.approved', 'citizen_verification.rejected',
        'citizen_verification.revoked', 'citizen_verification.document_purged',
        // Fraud and Spam Moderation (Module 2, Feature 4, Member-4).
        'moderation.case_queued', 'moderation.review_started', 'moderation.flags_upheld',
        'moderation.flags_dismissed', 'moderation.case_dismissed', 'moderation.report_hidden',
        'moderation.report_restored', 'moderation.user_warned', 'moderation.reporting_restricted',
        'moderation.flagging_restricted', 'moderation.restriction_revoked',
        // Multi-Admin Verification and Organization Assignment.
        'evidence_request.created', 'evidence_request.cancelled', 'evidence_request.reviewed',
        'assignment.created', 'assignment.reassigned', 'assignment.cancelled', 'assignment.progress_recorded',
        'organization.created', 'organization.updated', 'organization.activated', 'organization.deactivated',
        // Impact Stories and Documented Outcomes.
        'outcome.recorded', 'outcome.approved', 'outcome.rejected',
        'impact_story.created', 'impact_story.submitted', 'impact_story.approved', 'impact_story.changes_requested',
        'impact_story.rejected', 'impact_story.published', 'impact_story.withdrawn', 'impact_story.archived',
    ];

    /** The outer query supports ordinary SQL filtering, ordering and pagination. */
    public function query(): Builder
    {
        $history = DB::table('report_status_histories as h')
            ->join('reports as r', 'r.id', '=', 'h.report_id')
            ->leftJoin('users as u', 'u.id', '=', 'h.changed_by')
            ->where('r.status', '!=', ReportStatus::Draft->value)
            ->whereIn('h.to_status', ['under_review', 'needs_info', 'verified', 'rejected', 'action_taken', 'closed'])
            ->whereIn('h.from_status', ['submitted', 'under_review', 'needs_info', 'verified', 'action_taken'])
            ->selectRaw("'status' as source, h.id as event_id, h.created_at as occurred_at,
                CASE h.to_status
                    WHEN 'under_review' THEN CASE WHEN h.from_status = 'needs_info' THEN 'report.review_resumed' ELSE 'report.review_started' END
                    WHEN 'needs_info' THEN 'report.needs_info'
                    WHEN 'verified' THEN 'report.verified'
                    WHEN 'rejected' THEN 'report.rejected'
                    WHEN 'action_taken' THEN 'report.action_taken'
                    WHEN 'closed' THEN 'report.closed'
                END as action,
                h.changed_by as actor_id, u.name as actor_name, 'report' as subject_type,
                COALESCE(r.reference, r.uuid) as subject_identifier,
                CASE WHEN r.deleted_at IS NULL THEN r.uuid ELSE NULL END as report_uuid,
                NULL as institution_uuid, h.from_status as previous_state,
                h.to_status as new_state, h.note as reason");

        $evidence = DB::table('evidence_access_logs as l')
            ->join('evidence_items as e', 'e.id', '=', 'l.evidence_item_id')
            ->join('reports as r', 'r.id', '=', 'e.report_id')
            ->join('users as u', 'u.id', '=', 'l.user_id')
            ->where('u.is_admin', true)
            ->where('r.status', '!=', ReportStatus::Draft->value)
            ->whereIn('l.action', ['uploaded', 'previewed', 'downloaded', 'deleted', 'integrity_checked'])
            ->selectRaw("'evidence' as source, l.id as event_id, l.created_at as occurred_at,
                CASE l.action
                    WHEN 'uploaded' THEN 'evidence.uploaded'
                    WHEN 'previewed' THEN 'evidence.previewed'
                    WHEN 'downloaded' THEN 'evidence.downloaded'
                    WHEN 'deleted' THEN 'evidence.deleted'
                    WHEN 'integrity_checked' THEN 'evidence.integrity_checked'
                END as action,
                l.user_id as actor_id, u.name as actor_name, 'evidence' as subject_type,
                e.uuid as subject_identifier,
                CASE WHEN r.deleted_at IS NULL THEN r.uuid ELSE NULL END as report_uuid,
                NULL as institution_uuid, NULL as previous_state,
                NULL as new_state, NULL as reason");

        $trust = DB::table('trust_score_audit_logs as t')
            ->join('institutions as i', 'i.id', '=', 't.institution_id')
            ->leftJoin('users as u', 'u.id', '=', 't.triggered_by')
            ->selectRaw("'trust' as source, t.id as event_id, t.created_at as occurred_at,
                'trust.recalculated' as action, t.triggered_by as actor_id,
                u.name as actor_name, 'institution' as subject_type, i.uuid as subject_identifier,
                NULL as report_uuid, i.uuid as institution_uuid,
                t.previous_result as previous_state, t.new_result as new_state, t.reason as reason");

        $events = DB::table('admin_audit_events as a')
            ->leftJoin('reports as r', 'r.id', '=', 'a.report_id')
            ->leftJoin('users as u', 'u.id', '=', 'a.actor_id')
            ->where(fn (Builder $query) => $query->whereNull('r.id')->orWhere('r.status', '!=', ReportStatus::Draft->value))
            ->selectRaw("'admin' as source, a.id as event_id, a.created_at as occurred_at,
                a.action, a.actor_id, u.name as actor_name, a.subject_type,
                COALESCE(a.subject_reference, a.subject_id) as subject_identifier,
                CASE WHEN r.deleted_at IS NULL THEN r.uuid ELSE NULL END as report_uuid,
                NULL as institution_uuid, a.previous_state, a.new_state, a.reason");

        return DB::query()->fromSub($history->unionAll($evidence)->unionAll($trust)->unionAll($events), 'audit_events');
    }

    /** @param array<string, mixed> $filters */
    public function filtered(array $filters): Builder
    {
        $query = $this->query();
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $pattern = '%'.$search.'%';
            $query->where(fn (Builder $terms) => $terms
                ->where('subject_identifier', 'like', $pattern)
                ->orWhere('actor_name', 'like', $pattern));
        }
        if (! empty($filters['action'])) {
            $query->where('action', $filters['action']);
        }
        if (! empty($filters['administrator'])) {
            $query->where('actor_id', $filters['administrator']);
        }
        if (! empty($filters['from'])) {
            $query->where('occurred_at', '>=', Carbon::parse($filters['from'])->startOfDay()->format('Y-m-d H:i:s'));
        }
        if (! empty($filters['to'])) {
            $query->where('occurred_at', '<', Carbon::parse($filters['to'])->addDay()->startOfDay()->format('Y-m-d H:i:s'));
        }

        return $query->orderByDesc('occurred_at')->orderBy('source')->orderByDesc('event_id');
    }

    /** Includes historical actors even if they no longer have administrator access. */
    public function administrators(): Collection
    {
        return $this->query()->select(['actor_id as id', 'actor_name as name'])
            ->whereNotNull('actor_id')->whereNotNull('actor_name')
            ->distinct()->orderBy('name')->orderBy('id')->get();
    }

    /** Normalize only known, non-sensitive state fields after SQL pagination. */
    public function normalize(stdClass $event): stdClass
    {
        $event->occurred_at = Carbon::parse($event->occurred_at);
        $event->reason = (string) ($event->reason ?? '');
        $event->previous_state = $this->state($event->source, $event->previous_state);
        $event->new_state = $this->state($event->source, $event->new_state);

        return $event;
    }

    private function state(string $source, mixed $raw): array
    {
        if ($source === 'status') {
            return in_array($raw, ReportStatus::values(), true) ? ['status' => $raw] : [];
        }
        $data = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (! is_array($data)) {
            return [];
        }
        if ($source === 'trust') {
            $safe = [];
            if (in_array($data['status'] ?? null, array_column(TrustStatus::cases(), 'value'), true)) {
                $safe['status'] = $data['status'];
            }
            if (is_numeric($data['score'] ?? null)) {
                $safe['score'] = (float) $data['score'];
            }
            if (is_int($data['eligible_case_count'] ?? null)) {
                $safe['eligible_case_count'] = $data['eligible_case_count'];
            }

            return $safe;
        }

        $safe = [];
        if (in_array($data['case_stage'] ?? null, CaseStage::values(), true)) {
            $safe['case_stage'] = $data['case_stage'];
        }
        foreach (['approval_status' => ['pending', 'approved', 'rejected'], 'visibility' => ['published', 'hidden']] as $key => $values) {
            if (in_array($data[$key] ?? null, $values, true)) {
                $safe[$key] = $data[$key];
            }
        }
        // Multi-Admin Verification workflow states (closed vocabularies only).
        foreach ([
            'request_status' => ReportEvidenceRequest::STATUSES,
            'assignment_status' => ReportOrganizationAssignment::STATUSES,
            // Impact Stories and Documented Outcomes.
            'story_status' => ImpactStory::STATUSES,
            'verification_status' => ['pending', 'approved', 'rejected'],
        ] as $key => $values) {
            if (in_array($data[$key] ?? null, $values, true)) {
                $safe[$key] = $data[$key];
            }
        }
        foreach (['publication_requested', 'privacy_cleared', 'revoked', 'is_active'] as $key) {
            if (is_bool($data[$key] ?? null)) {
                $safe[$key] = $data[$key];
            }
        }
        if (is_int($data['version'] ?? null)) {
            $safe['version'] = $data['version'];
        }

        return $safe;
    }
}
