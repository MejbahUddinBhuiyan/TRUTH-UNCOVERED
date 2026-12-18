<?php

namespace App\Services\Notifications;

use App\Enums\ReportStatus;
use App\Jobs\SendEmailNotification;
use App\Models\EmailNotification;
use App\Models\Organization;
use App\Models\Report;
use App\Models\ReportEvidenceRequest;
use App\Models\ReportOrganizationAssignment;
use App\Models\ReportStatusHistory;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Creates one de-duplicated delivery record per citizen-facing event and
 * queues it only after the surrounding database transaction commits.
 */
class ReportNotificationService
{
    /** Status changes that produce a citizen email. */
    public const NOTIFIABLE_STATUSES = [
        ReportStatus::Submitted, ReportStatus::UnderReview, ReportStatus::NeedsInfo, ReportStatus::Verified,
        ReportStatus::Rejected, ReportStatus::ActionTaken, ReportStatus::Closed,
    ];

    public function __construct(private readonly BrevoEmailService $brevo) {}

    public function statusChanged(ReportStatusHistory $history): void
    {
        $to = $history->to_status instanceof ReportStatus ? $history->to_status : ReportStatus::tryFrom((string) $history->to_status);
        if ($to === null || $history->from_status === null || ! in_array($to, self::NOTIFIABLE_STATUSES, true)) {
            return;
        }
        $report = Report::query()->find($history->report_id);
        if ($report === null) {
            return;
        }

        $event = 'report.status_changed';
        if ($to === ReportStatus::NeedsInfo
            && ReportEvidenceRequest::query()->where('active_lock', $report->getKey())->exists()) {
            $event = 'report.evidence_requested';
        }

        $this->queue($event, $report, ['status' => $to->value], 'status-history:'.$history->getKey());
    }

    public function organizationAssigned(Report $report, ReportOrganizationAssignment $assignment, Organization $organization): void
    {
        $this->queue('report.organization_assigned', $report, ['organization' => $organization->uuid], 'assignment:'.$assignment->uuid);
    }

    /** Only progress updates an administrator marked as visible to the citizen. */
    public function progressUpdated(Report $report, int $assignmentEventId): void
    {
        $this->queue('report.progress_updated', $report, [], 'assignment-event:'.$assignmentEventId);
    }

    /** Tells the requesting administrator (not the citizen) that a response arrived. */
    public function evidenceResponseReceived(ReportEvidenceRequest $request, Report $report): void
    {
        if ($request->requested_by === null) {
            return;
        }
        $this->queue('report.evidence_response_received', $report, [], 'evidence-response:'.$request->uuid.':'.$request->version, $request->requested_by);
    }

    /** @param array<string, string> $context */
    public function queue(string $event, Report $report, array $context, string $dedupeKey, ?int $recipientId = null): void
    {
        $reportId = $report->getKey();
        $userId = $recipientId ?? $report->user_id;

        DB::afterCommit(function () use ($event, $reportId, $userId, $context, $dedupeKey): void {
            if (EmailNotification::query()->where('dedupe_key', mb_substr($dedupeKey, 0, 190))->exists()) {
                return; // already recorded: never send twice
            }
            $recipient = $userId ? User::query()->find($userId) : null;

            try {
                $notification = EmailNotification::create([
                    'dedupe_key' => mb_substr($dedupeKey, 0, 190),
                    'event' => $event,
                    'user_id' => $recipient?->getKey(),
                    'report_id' => $reportId,
                    'locale' => in_array($recipient?->preferred_locale, ['en', 'bn'], true) ? $recipient->preferred_locale : 'en',
                    'status' => EmailNotification::PENDING,
                    'context' => $context,
                ]);
            } catch (UniqueConstraintViolationException) {
                // Unique dedupe key: this event was already recorded. Never send twice.
                return;
            }

            $skip = match (true) {
                $recipient === null || blank($recipient->email) => 'no_recipient',
                ! (bool) config('services.brevo.enabled') => 'disabled',
                ! $this->brevo->isConfigured() => 'not_configured',
                default => null,
            };
            if ($skip !== null) {
                $notification->forceFill(['status' => EmailNotification::SKIPPED, 'skip_reason' => $skip])->save();

                return;
            }

            $notification->forceFill(['status' => EmailNotification::QUEUED, 'queued_at' => now()])->save();
            SendEmailNotification::dispatch($notification->getKey())
                ->onQueue((string) config('services.brevo.queue', 'default'));
        });
    }
}
