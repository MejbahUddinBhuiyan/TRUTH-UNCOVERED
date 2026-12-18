<?php

namespace App\Services\MultiAdmin;

use App\Enums\ReportStatus;
use App\Models\Organization;
use App\Models\Report;
use App\Models\ReportAssignmentEvent;
use App\Models\ReportOrganizationAssignment as Assignment;
use App\Models\User;
use App\Services\Notifications\ReportNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Assigns verified cases to responsible organizations. Exactly one active
 * assignment per report is guaranteed by the unique `active_lock` column and
 * every write locks the report row first, so two administrators cannot
 * create conflicting assignments.
 */
class OrganizationAssignmentService
{
    public const ASSIGNABLE_STATUSES = [ReportStatus::Verified, ReportStatus::ActionTaken];

    public function __construct(private readonly ReportNotificationService $notifications) {}

    /** Snapshot token rendered into assignment forms. */
    public function revision(Report $report): string
    {
        $latest = Assignment::query()->where('report_id', $report->getKey())->orderByDesc('id')->first(['id', 'version', 'status']);

        return hash('sha256', implode('|', [
            $report->getKey(), $report->status->value, $latest?->id ?? 0, $latest?->version ?? 0, $latest?->status ?? '',
        ]));
    }

    public function canAssign(Report $report): bool
    {
        return in_array($report->status, self::ASSIGNABLE_STATUSES, true);
    }

    public function assign(
        Report $report,
        User $admin,
        Organization $organization,
        string $reason,
        ?string $instructions,
        ?string $publicNote,
        string $expectedRevision
    ): Assignment {
        MultiAdminGuard::requireAdmin($admin);
        [$reason, $instructions, $publicNote] = $this->validated($reason, $instructions, $publicNote);

        return DB::transaction(function () use ($report, $admin, $organization, $reason, $instructions, $publicNote, $expectedRevision): Assignment {
            $current = $this->lockReport($report, $expectedRevision);
            if (! $this->canAssign($current)) {
                throw ValidationException::withMessages(['organization' => __('multi_admin.validation.assign_status')]);
            }
            if (Assignment::query()->where('active_lock', $current->getKey())->exists()) {
                throw ValidationException::withMessages(['organization' => __('multi_admin.validation.already_assigned')]);
            }

            return $this->createAssignment($current, $admin, $this->activeOrganization($organization), $reason, $instructions, $publicNote, 'assigned');
        }, 3);
    }

    public function reassign(
        Assignment $assignment,
        User $admin,
        Organization $organization,
        string $reason,
        ?string $instructions,
        ?string $publicNote,
        string $expectedRevision
    ): Assignment {
        MultiAdminGuard::requireAdmin($admin);
        [$reason, $instructions, $publicNote] = $this->validated($reason, $instructions, $publicNote);

        return DB::transaction(function () use ($assignment, $admin, $organization, $reason, $instructions, $publicNote, $expectedRevision): Assignment {
            $report = $this->lockReport($assignment->report, $expectedRevision);
            $current = Assignment::query()->whereKey($assignment->getKey())->lockForUpdate()->firstOrFail();
            if (! $current->isActive()) {
                throw MultiAdminGuard::stale('organization');
            }
            $organization = $this->activeOrganization($organization);
            if ($organization->is($current->organization)) {
                throw ValidationException::withMessages(['organization' => __('multi_admin.validation.same_organization')]);
            }

            $this->end($current, $admin, Assignment::REASSIGNED, $reason, 'reassigned');

            return $this->createAssignment($report, $admin, $organization, $reason, $instructions, $publicNote, 'reassigned', $current);
        }, 3);
    }

    public function cancel(Assignment $assignment, User $admin, string $reason, string $expectedRevision): Assignment
    {
        MultiAdminGuard::requireAdmin($admin);
        [$reason] = $this->validated($reason, null, null);

        return DB::transaction(function () use ($assignment, $admin, $reason, $expectedRevision): Assignment {
            $report = $this->lockReport($assignment->report, $expectedRevision);
            $current = Assignment::query()->whereKey($assignment->getKey())->lockForUpdate()->firstOrFail();
            if (! $current->isActive()) {
                throw MultiAdminGuard::stale('reason');
            }
            $previous = $current->status;
            $this->end($current, $admin, Assignment::CANCELLED, $reason, 'cancelled');
            MultiAdminGuard::audit($admin, 'assignment.cancelled', 'assignment', $current->uuid, $report,
                ['assignment_status' => $previous], ['assignment_status' => Assignment::CANCELLED, 'version' => $current->version], $reason);

            return $current;
        }, 3);
    }

    public function recordProgress(
        Assignment $assignment,
        User $admin,
        string $status,
        string $note,
        bool $visibleToCitizen,
        string $expectedRevision
    ): Assignment {
        MultiAdminGuard::requireAdmin($admin);
        $note = MultiAdminGuard::clean($note);
        if (mb_strlen($note) < 10 || mb_strlen($note) > 2000) {
            throw ValidationException::withMessages(['note' => __('multi_admin.validation.progress_note')]);
        }
        if (! in_array($status, [Assignment::IN_PROGRESS, Assignment::COMPLETED], true)) {
            throw ValidationException::withMessages(['progress_status' => __('multi_admin.validation.progress_status')]);
        }

        return DB::transaction(function () use ($assignment, $admin, $status, $note, $visibleToCitizen, $expectedRevision): Assignment {
            $report = $this->lockReport($assignment->report, $expectedRevision);
            $current = Assignment::query()->whereKey($assignment->getKey())->lockForUpdate()->firstOrFail();
            if (! $current->isActive()) {
                throw MultiAdminGuard::stale('note');
            }
            $previous = $current->status;
            $current->status = $status;
            $current->version++;
            if ($status === Assignment::COMPLETED) {
                $current->active_lock = null;
                $current->ended_at = now();
                $current->ended_by = $admin->getKey();
            }
            $current->save();

            $event = ReportAssignmentEvent::create([
                'assignment_id' => $current->getKey(), 'actor_id' => $admin->getKey(), 'type' => 'progress',
                'from_status' => $previous, 'to_status' => $status, 'note' => $note,
                'visible_to_citizen' => $visibleToCitizen, 'created_at' => now(),
            ]);
            if ($visibleToCitizen) {
                $this->notifications->progressUpdated($report, $event->getKey());
            }
            MultiAdminGuard::audit($admin, 'assignment.progress_recorded', 'assignment', $current->uuid, $report,
                ['assignment_status' => $previous], ['assignment_status' => $status, 'version' => $current->version], $note);

            return $current;
        }, 3);
    }

    private function lockReport(Report $report, string $expectedRevision): Report
    {
        $current = Report::query()->whereKey($report->getKey())->lockForUpdate()->firstOrFail();
        if (! hash_equals($this->revision($current), $expectedRevision)) {
            throw MultiAdminGuard::stale('organization');
        }

        return $current;
    }

    private function activeOrganization(Organization $organization): Organization
    {
        $fresh = Organization::query()->whereKey($organization->getKey())->lockForUpdate()->first();
        if ($fresh === null || ! $fresh->is_active) {
            throw ValidationException::withMessages(['organization' => __('multi_admin.validation.organization_inactive')]);
        }

        return $fresh;
    }

    private function createAssignment(
        Report $report,
        User $admin,
        Organization $organization,
        string $reason,
        ?string $instructions,
        ?string $publicNote,
        string $eventType,
        ?Assignment $previous = null
    ): Assignment {
        $assignment = Assignment::create([
            'report_id' => $report->getKey(),
            'organization_id' => $organization->getKey(),
            'assigned_by' => $admin->getKey(),
            'status' => Assignment::ASSIGNED,
            'active_lock' => $report->getKey(),
            'reason' => $reason,
            'instructions' => $instructions,
            'public_note' => $publicNote,
            'assigned_at' => now(),
        ]);
        ReportAssignmentEvent::create([
            'assignment_id' => $assignment->getKey(), 'actor_id' => $admin->getKey(), 'type' => $eventType,
            'from_status' => null, 'to_status' => Assignment::ASSIGNED, 'note' => $reason,
            // The reason is administrator-only; citizens see `public_note` instead.
            'visible_to_citizen' => false, 'created_at' => now(),
        ]);
        MultiAdminGuard::audit($admin, $previous ? 'assignment.reassigned' : 'assignment.created', 'assignment', $assignment->uuid, $report,
            $previous ? ['organization' => $previous->organization?->name] : [],
            ['assignment_status' => Assignment::ASSIGNED, 'organization' => $organization->name, 'version' => 1], $reason);

        $this->notifications->organizationAssigned($report, $assignment, $organization);

        return $assignment;
    }

    private function end(Assignment $assignment, User $admin, string $status, string $reason, string $eventType): void
    {
        $previous = $assignment->status;
        $assignment->forceFill([
            'status' => $status, 'active_lock' => null, 'ended_at' => now(),
            'ended_by' => $admin->getKey(), 'end_reason' => $reason, 'version' => $assignment->version + 1,
        ])->save();
        ReportAssignmentEvent::create([
            'assignment_id' => $assignment->getKey(), 'actor_id' => $admin->getKey(), 'type' => $eventType,
            'from_status' => $previous, 'to_status' => $status, 'note' => $reason,
            'visible_to_citizen' => false, 'created_at' => now(),
        ]);
    }

    /** @return array{0: string, 1: ?string, 2: ?string} */
    private function validated(string $reason, ?string $instructions, ?string $publicNote): array
    {
        $reason = MultiAdminGuard::clean($reason);
        $instructions = filled($instructions) ? MultiAdminGuard::clean($instructions) : null;
        $publicNote = filled($publicNote) ? MultiAdminGuard::clean($publicNote) : null;
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 2000) {
            throw ValidationException::withMessages(['reason' => __('multi_admin.validation.reason')]);
        }
        if ($instructions !== null && mb_strlen($instructions) > 2000) {
            throw ValidationException::withMessages(['instructions' => __('multi_admin.validation.instructions')]);
        }
        if ($publicNote !== null && mb_strlen($publicNote) > 500) {
            throw ValidationException::withMessages(['public_note' => __('multi_admin.validation.public_note')]);
        }

        return [$reason, $instructions, $publicNote];
    }
}
