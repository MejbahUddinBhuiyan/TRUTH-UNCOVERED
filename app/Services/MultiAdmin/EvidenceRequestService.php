<?php

namespace App\Services\MultiAdmin;

use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\ReportEvidenceRequest;
use App\Models\User;
use App\Services\AdminReportVerificationService;
use App\Services\Notifications\ReportNotificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Structured "request additional evidence" workflow. It reuses the existing
 * under_review -> needs_info -> under_review status lifecycle and the
 * existing Evidence Vault for uploads; it only adds the structured request.
 */
class EvidenceRequestService
{
    public function __construct(
        private readonly AdminReportVerificationService $verification,
        private readonly ReportNotificationService $notifications,
    ) {}

    public function create(
        Report $report,
        User $admin,
        string $title,
        string $instructions,
        ?string $internalNote,
        ?string $dueDate,
        string $expectedRevision
    ): ReportEvidenceRequest {
        MultiAdminGuard::requireAdmin($admin);
        $title = MultiAdminGuard::clean($title);
        $instructions = MultiAdminGuard::clean($instructions);
        $internalNote = filled($internalNote) ? MultiAdminGuard::clean($internalNote) : null;

        if (mb_strlen($title) < 5 || mb_strlen($title) > 160) {
            throw ValidationException::withMessages(['title' => __('multi_admin.validation.request_title')]);
        }
        if (mb_strlen($instructions) < 10 || mb_strlen($instructions) > 2000) {
            throw ValidationException::withMessages(['instructions' => __('multi_admin.validation.instructions')]);
        }

        return DB::transaction(function () use ($report, $admin, $title, $instructions, $internalNote, $dueDate, $expectedRevision): ReportEvidenceRequest {
            $current = Report::query()->whereKey($report->getKey())->lockForUpdate()->firstOrFail();

            if (! hash_equals($this->verification->revision($current), $expectedRevision)) {
                throw MultiAdminGuard::stale('title');
            }
            if ($current->status !== ReportStatus::UnderReview) {
                throw ValidationException::withMessages(['title' => __('multi_admin.validation.request_status')]);
            }
            if (ReportEvidenceRequest::query()->where('active_lock', $current->getKey())->exists()) {
                throw ValidationException::withMessages(['title' => __('multi_admin.validation.request_open')]);
            }

            $request = ReportEvidenceRequest::create([
                'report_id' => $current->getKey(),
                'requested_by' => $admin->getKey(),
                'title' => $title,
                'instructions' => $instructions,
                'internal_note' => $internalNote,
                'due_date' => $dueDate ? Carbon::parse($dueDate)->toDateString() : null,
                'status' => ReportEvidenceRequest::PENDING,
                'active_lock' => $current->getKey(),
            ]);

            // Reuse the existing audited status transition (history + revision checks).
            $this->verification->transition(
                $current, $admin, ReportStatus::NeedsInfo,
                mb_substr($title.': '.$instructions, 0, 2000), $expectedRevision, $internalNote
            );

            MultiAdminGuard::audit($admin, 'evidence_request.created', 'evidence_request', $request->uuid, $current,
                [], ['request_status' => ReportEvidenceRequest::PENDING, 'version' => 1],
                $internalNote ?? __('multi_admin.audit_reasons.request_created'));

            return $request;
        }, 3);
    }

    public function respond(ReportEvidenceRequest $request, User $citizen, ?string $text, int $expectedVersion): ReportEvidenceRequest
    {
        $text = filled($text) ? MultiAdminGuard::clean($text) : null;

        return DB::transaction(function () use ($request, $citizen, $text, $expectedVersion): ReportEvidenceRequest {
            $current = ReportEvidenceRequest::query()->whereKey($request->getKey())->lockForUpdate()->firstOrFail();
            $report = Report::query()->whereKey($current->report_id)->lockForUpdate()->firstOrFail();

            if ($report->user_id !== $citizen->getKey()) {
                throw new AuthorizationException;
            }
            if ($current->version !== $expectedVersion) {
                throw ValidationException::withMessages(['response_text' => __('multi_admin.validation.response_stale')]);
            }
            if (! $current->isOpen() || $report->status !== ReportStatus::NeedsInfo) {
                throw ValidationException::withMessages(['response_text' => __('multi_admin.validation.request_closed')]);
            }

            $evidenceCount = $report->evidenceItems()->where('created_at', '>=', $current->created_at)->count();
            if ($text !== null && (mb_strlen($text) < 10 || mb_strlen($text) > 2000)) {
                throw ValidationException::withMessages(['response_text' => __('multi_admin.validation.response_length')]);
            }
            if ($text === null && $evidenceCount === 0) {
                throw ValidationException::withMessages(['response_text' => __('multi_admin.validation.response_required')]);
            }

            $current->forceFill([
                'response_text' => $text ?? $current->response_text,
                'response_evidence_count' => $evidenceCount,
                'responded_at' => now(),
                'status' => ReportEvidenceRequest::RESPONDED,
                'version' => $expectedVersion + 1,
            ])->save();
            $this->notifications->evidenceResponseReceived($current, $report);

            return $current;
        }, 3);
    }

    public function cancel(ReportEvidenceRequest $request, User $admin, string $reason, int $expectedVersion): ReportEvidenceRequest
    {
        MultiAdminGuard::requireAdmin($admin);
        $reason = MultiAdminGuard::clean($reason);
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['reason' => __('multi_admin.validation.reason')]);
        }

        return DB::transaction(function () use ($request, $admin, $reason, $expectedVersion): ReportEvidenceRequest {
            $current = ReportEvidenceRequest::query()->whereKey($request->getKey())->lockForUpdate()->firstOrFail();
            if ($current->version !== $expectedVersion) {
                throw MultiAdminGuard::stale('reason');
            }
            if (! $current->isOpen()) {
                throw ValidationException::withMessages(['reason' => __('multi_admin.validation.request_closed')]);
            }
            $previous = $current->status;
            $this->close($current, ReportEvidenceRequest::CANCELLED, $admin, $reason);

            MultiAdminGuard::audit($admin, 'evidence_request.cancelled', 'evidence_request', $current->uuid, $current->report,
                ['request_status' => $previous, 'version' => $expectedVersion],
                ['request_status' => ReportEvidenceRequest::CANCELLED, 'version' => $current->version], $reason);

            return $current;
        }, 3);
    }

    /** Called inside the status transaction when an admin resumes review (needs_info -> under_review). */
    public function markReviewed(Report $report, ?User $admin, string $note): void
    {
        ReportEvidenceRequest::query()->where('active_lock', $report->getKey())->lockForUpdate()->get()
            ->each(function (ReportEvidenceRequest $request) use ($report, $admin, $note): void {
                $previous = $request->status;
                $this->close($request, ReportEvidenceRequest::REVIEWED, $admin, $note);
                if ($admin !== null) {
                    MultiAdminGuard::audit($admin, 'evidence_request.reviewed', 'evidence_request', $request->uuid, $report,
                        ['request_status' => $previous], ['request_status' => ReportEvidenceRequest::REVIEWED, 'version' => $request->version], $note);
                }
            });
    }

    private function close(ReportEvidenceRequest $request, string $status, ?User $admin, string $reason): void
    {
        $request->forceFill([
            'status' => $status,
            'active_lock' => null,
            'closed_by' => $admin?->getKey(),
            'closed_at' => now(),
            'close_reason' => mb_substr($reason, 0, 1000),
            'version' => $request->version + 1,
        ])->save();
    }
}
