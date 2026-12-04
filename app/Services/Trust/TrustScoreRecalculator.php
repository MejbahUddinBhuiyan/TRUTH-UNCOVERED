<?php

namespace App\Services\Trust;

use App\Models\Institution;
use App\Models\InstitutionTrustScore;
use App\Models\TrustScoreAuditLog;
use App\Models\TrustScoreContribution;
use App\Models\VerifiedCaseOutcome;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Loads an institution's case outcomes, runs the calculator and stores
 * the result, its contributions and an audit log in ONE transaction.
 *
 * Running it twice in a row gives exactly the same stored result
 * (idempotent), so retries are always safe.
 */
class TrustScoreRecalculator
{
    public function __construct(
        private readonly TrustScoreCalculator $calculator,
    ) {}

    public function recalculate(
        Institution $institution,
        string $reason = 'manual',
        ?int $triggeredBy = null,
    ): InstitutionTrustScore {
        return DB::transaction(function () use ($institution, $reason, $triggeredBy) {
            $existing = InstitutionTrustScore::query()
                ->where('institution_id', $institution->id)
                ->lockForUpdate()
                ->first();

            $previous = $existing?->snapshot();

            $result = $this->calculator->calculate(
                $this->eligibleCases($institution)
            );

            $score = InstitutionTrustScore::updateOrCreate(
                ['institution_id' => $institution->id],
                [
                    'score' => $result->score,
                    'estimate' => $result->estimate,
                    'outcome_score' => $result->outcomeScore,
                    'responsiveness_score' => $result->responsivenessScore,
                    'status' => $result->status,
                    'eligible_case_count' => $result->eligibleCaseCount,
                    'resolved_count' => $result->resolvedCount,
                    'partially_resolved_count' => $result->partiallyResolvedCount,
                    'unresolved_count' => $result->unresolvedCount,
                    'response_sample_count' => $result->responseSampleCount,
                    'average_response_days' => $result->averageResponseDays,
                    'calculation_version' => $result->version,
                    'calculated_at' => now(),
                ]
            );

            // Replace contributions so they always match the stored score.
            TrustScoreContribution::query()
                ->where('institution_id', $institution->id)
                ->delete();

            $now = now();
            $rows = array_map(fn (array $c) => [
                'institution_trust_score_id' => $score->id,
                'institution_id' => $institution->id,
                'verified_case_outcome_id' => $c['source_id'],
                'case_uuid' => $c['case_uuid'],
                'outcome' => $c['outcome'],
                'outcome_points' => $c['outcome_points'],
                'response_days' => $c['response_days'],
                'response_points' => $c['response_points'],
                'calculation_version' => $result->version,
                'created_at' => $now,
                'updated_at' => $now,
            ], $result->contributions);

            foreach (array_chunk($rows, 500) as $chunk) {
                TrustScoreContribution::insert($chunk);
            }

            $new = $score->refresh()->snapshot();

            TrustScoreAuditLog::create([
                'institution_id' => $institution->id,
                'triggered_by' => $triggeredBy,
                'reason' => mb_substr($reason, 0, 60),
                'previous_result' => $previous,
                'new_result' => $new,
                'changed' => $previous !== $new,
                'calculation_version' => $result->version,
            ]);

            return $score;
        }, 3);
    }

    /**
     * The latest record of each case decides whether it counts.
     * A case that was verified and later disputed therefore drops out,
     * and duplicate rows of the same case count only once.
     *
     * @return Collection<int, CaseOutcomeInput>
     */
    public function eligibleCases(Institution $institution): Collection
    {
        return VerifiedCaseOutcome::query()
            ->where('institution_id', $institution->id)
            ->orderBy('case_uuid')
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->get()
            ->unique('case_uuid')
            ->filter(fn (VerifiedCaseOutcome $row) => $row->isEligible())
            ->map(fn (VerifiedCaseOutcome $row) => new CaseOutcomeInput(
                caseUuid: $row->case_uuid,
                outcome: $row->outcome,
                responseDays: $row->response_days,
                sourceId: $row->id,
            ))
            ->values();
    }
}
