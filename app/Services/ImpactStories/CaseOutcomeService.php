<?php

namespace App\Services\ImpactStories;

use App\Models\CaseOutcome;
use App\Models\ImpactStory;
use App\Models\Report;
use App\Models\User;
use App\Services\MultiAdmin\MultiAdminGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CaseOutcomeService
{
    public function __construct(private readonly ImpactStoryService $stories) {}

    public function canRecord(Report $report): bool
    {
        return in_array($report->status, ImpactStory::ELIGIBLE_REPORT_STATUSES, true);
    }

    /** @param array<string, mixed> $data */
    public function record(Report $report, User $admin, array $data, ?int $expectedVersion): CaseOutcome
    {
        MultiAdminGuard::requireAdmin($admin);

        return DB::transaction(function () use ($report, $admin, $data, $expectedVersion): CaseOutcome {
            $current = Report::query()->whereKey($report->getKey())->lockForUpdate()->firstOrFail();
            if (! $this->canRecord($current)) {
                throw ValidationException::withMessages(['outcome_type' => __('impact.validation.outcome_case')]);
            }
            $outcome = CaseOutcome::query()->where('report_id', $current->getKey())->lockForUpdate()->first();
            if (($outcome?->version) !== $expectedVersion) {
                throw ValidationException::withMessages(['outcome_type' => __('impact.validation.stale')]);
            }

            $attributes = [
                'outcome_type' => $data['outcome_type'],
                'outcome_date' => $data['outcome_date'],
                'internal_explanation' => MultiAdminGuard::clean($data['internal_explanation']),
                'supporting_reference' => filled($data['supporting_reference'] ?? null) ? MultiAdminGuard::clean($data['supporting_reference']) : null,
                'public_summary_en' => MultiAdminGuard::clean($data['public_summary_en']),
                'public_summary_bn' => filled($data['public_summary_bn'] ?? null) ? MultiAdminGuard::clean($data['public_summary_bn']) : null,
                // Any change needs a fresh, independent verification.
                'verification_status' => CaseOutcome::PENDING,
                'verified_by' => null,
                'verified_at' => null,
                'verification_note' => null,
            ];

            if ($outcome === null) {
                $outcome = CaseOutcome::create($attributes + ['report_id' => $current->getKey(), 'recorded_by' => $admin->getKey()])->refresh();
            } else {
                $outcome->forceFill($attributes + ['recorded_by' => $admin->getKey(), 'version' => $outcome->version + 1])->save();
                // Changed outcome evidence: stories built on it must be reviewed again.
                $this->stories->returnToDraftAfterOutcomeChange($current, $admin);
            }

            MultiAdminGuard::audit($admin, 'outcome.recorded', 'report', $current->uuid, $current, [],
                ['verification_status' => CaseOutcome::PENDING, 'version' => $outcome->version], __('impact.audit.outcome_recorded'));

            return $outcome;
        }, 3);
    }

    public function verify(CaseOutcome $outcome, User $admin, bool $approve, ?string $note, int $expectedVersion): CaseOutcome
    {
        MultiAdminGuard::requireAdmin($admin);

        return DB::transaction(function () use ($outcome, $admin, $approve, $note, $expectedVersion): CaseOutcome {
            $current = CaseOutcome::query()->whereKey($outcome->getKey())->lockForUpdate()->firstOrFail();
            if ($current->version !== $expectedVersion || $current->verification_status !== CaseOutcome::PENDING) {
                throw ValidationException::withMessages(['verification' => __('impact.validation.stale')]);
            }
            if ($current->recorded_by === $admin->getKey()) {
                throw ValidationException::withMessages(['verification' => __('impact.validation.independent_outcome')]);
            }
            $note = filled($note) ? MultiAdminGuard::clean($note) : null;
            if (! $approve && (mb_strlen((string) $note) < 10)) {
                throw ValidationException::withMessages(['verification_note' => __('impact.validation.reason')]);
            }

            $status = $approve ? CaseOutcome::APPROVED : CaseOutcome::REJECTED;
            $current->forceFill([
                'verification_status' => $status, 'verified_by' => $admin->getKey(), 'verified_at' => now(),
                'verification_note' => $note, 'version' => $current->version + 1,
            ])->save();

            MultiAdminGuard::audit($admin, $approve ? 'outcome.approved' : 'outcome.rejected', 'report', $current->report->uuid, $current->report,
                ['verification_status' => CaseOutcome::PENDING], ['verification_status' => $status, 'version' => $current->version],
                $note ?? __('impact.audit.outcome_approved'));

            return $current;
        }, 3);
    }
}
