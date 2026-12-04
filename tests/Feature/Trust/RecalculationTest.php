<?php

namespace Tests\Feature\Trust;

use App\Enums\OutcomeClassification;
use App\Enums\TrustStatus;
use App\Enums\VerificationState;
use App\Models\Institution;
use App\Models\TrustScoreAuditLog;
use App\Models\TrustScoreContribution;
use App\Models\VerifiedCaseOutcome;
use App\Services\Trust\TrustScoreRecalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecalculationTest extends TestCase
{
    use RefreshDatabase;

    private function institution(): Institution
    {
        return Institution::factory()->create();
    }

    public function test_relationships_are_wired(): void
    {
        $institution = $this->institution();
        $outcome = VerifiedCaseOutcome::factory()->for($institution)->create();

        $institution->refresh();

        $this->assertTrue($outcome->institution->is($institution));
        $this->assertCount(1, $institution->caseOutcomes);
        $this->assertNotNull($institution->trustScore);
        $this->assertCount(1, $institution->trustContributions);
        $this->assertTrue($institution->trustScore->contributions->first()->caseOutcome->is($outcome));
        $this->assertNotEmpty($institution->trustAuditLogs);
    }

    public function test_creating_an_outcome_recalculates_automatically(): void
    {
        $institution = $this->institution();

        VerifiedCaseOutcome::factory()->count(5)->for($institution)->resolved()->create();

        $score = $institution->trustScore()->first();
        $this->assertSame(TrustStatus::Scored, $score->status);
        $this->assertSame(5, $score->eligible_case_count);
        // Outcome (250 + 500) / 10 = 75; responsiveness has no data → 50; 0.8×75 + 0.2×50 = 70
        $this->assertSame(70.0, $score->score);
    }

    public function test_unverified_and_ineligible_records_never_affect_the_score(): void
    {
        $institution = $this->institution();

        foreach ([
            VerificationState::Unverified,
            VerificationState::UnderInvestigation,
            VerificationState::PublicSummaryApproved,
            VerificationState::Disputed,
            VerificationState::Ineligible,
        ] as $state) {
            VerifiedCaseOutcome::factory()->for($institution)->count(3)->create([
                'verification_state' => $state,
                'outcome' => OutcomeClassification::Pending,
            ]);
        }

        // Verified but no final outcome yet: also ignored.
        VerifiedCaseOutcome::factory()->for($institution)->create(['outcome' => OutcomeClassification::Pending]);

        $score = $institution->trustScore()->first();
        $this->assertSame(TrustStatus::NoData, $score->status);
        $this->assertSame(0, $score->eligible_case_count);
        $this->assertNull($score->score);
        $this->assertSame(0, TrustScoreContribution::count());
    }

    public function test_duplicate_records_of_one_case_count_once(): void
    {
        $institution = $this->institution();

        VerifiedCaseOutcome::factory()->for($institution)->count(4)->create(['case_uuid' => '11111111-1111-4111-8111-111111111111']);
        VerifiedCaseOutcome::factory()->for($institution)->create();

        $score = $institution->trustScore()->first();
        $this->assertSame(2, $score->eligible_case_count);
        $this->assertSame(2, TrustScoreContribution::where('institution_id', $institution->id)->count());
    }

    public function test_the_latest_record_of_a_case_decides(): void
    {
        $institution = $this->institution();
        $case = '22222222-2222-4222-8222-222222222222';

        VerifiedCaseOutcome::factory()->for($institution)->unresolved()->create([
            'case_uuid' => $case, 'effective_date' => '2026-01-01',
        ]);
        VerifiedCaseOutcome::factory()->for($institution)->resolved()->create([
            'case_uuid' => $case, 'effective_date' => '2026-03-01',
        ]);

        $score = $institution->trustScore()->first();
        $this->assertSame(1, $score->resolved_count);
        $this->assertSame(0, $score->unresolved_count);

        // A later dispute removes the case entirely.
        VerifiedCaseOutcome::factory()->for($institution)->create([
            'case_uuid' => $case,
            'effective_date' => '2026-05-01',
            'verification_state' => VerificationState::Disputed,
            'outcome' => OutcomeClassification::Pending,
        ]);

        $this->assertSame(0, $institution->trustScore()->first()->eligible_case_count);
    }

    public function test_recalculation_is_idempotent(): void
    {
        $institution = $this->institution();
        VerifiedCaseOutcome::factory()->for($institution)->count(6)->resolved()->respondedIn(12)->create();

        $recalculator = app(TrustScoreRecalculator::class);

        $first = $recalculator->recalculate($institution, 'test')->snapshot();
        $second = $recalculator->recalculate($institution, 'test')->snapshot();

        $this->assertSame($first, $second);
        $this->assertSame(6, TrustScoreContribution::where('institution_id', $institution->id)->count());

        $last = TrustScoreAuditLog::where('institution_id', $institution->id)->latest('id')->first();
        $this->assertFalse($last->changed);
        $this->assertSame('test', $last->reason);
    }

    public function test_changing_an_outcome_updates_the_score_and_writes_an_audit_log(): void
    {
        $institution = $this->institution();
        $outcomes = VerifiedCaseOutcome::factory()->for($institution)->count(5)->resolved()->create();
        $before = $institution->trustScore()->first()->score;
        $logsBefore = TrustScoreAuditLog::count();

        $outcomes->first()->update(['outcome' => OutcomeClassification::Unresolved]);

        $after = $institution->trustScore()->first();
        $this->assertLessThan($before, $after->score);
        $this->assertSame(1, $after->unresolved_count);

        $log = TrustScoreAuditLog::latest('id')->first();
        $this->assertSame($logsBefore + 1, TrustScoreAuditLog::count());
        $this->assertSame('outcome_updated', $log->reason);
        $this->assertTrue($log->changed);
        // JSON stores 70.0 as 70, so compare numerically.
        $this->assertEquals($before, $log->previous_result['score']);
        $this->assertEquals($after->score, $log->new_result['score']);
        $this->assertSame(config('trust.version'), $log->calculation_version);
    }

    public function test_editing_only_the_review_note_does_not_recalculate(): void
    {
        $institution = $this->institution();
        $outcome = VerifiedCaseOutcome::factory()->for($institution)->create();
        $logs = TrustScoreAuditLog::count();

        $outcome->update(['review_note' => 'Typo fixed']);

        $this->assertSame($logs, TrustScoreAuditLog::count());
    }

    public function test_moving_an_outcome_recalculates_both_institutions(): void
    {
        $a = $this->institution();
        $b = $this->institution();
        $outcome = VerifiedCaseOutcome::factory()->for($a)->create();

        $outcome->update(['institution_id' => $b->id]);

        $this->assertSame(0, $a->trustScore()->first()->eligible_case_count);
        $this->assertSame(1, $b->trustScore()->first()->eligible_case_count);
    }

    public function test_deleting_an_outcome_recalculates(): void
    {
        $institution = $this->institution();
        $outcomes = VerifiedCaseOutcome::factory()->for($institution)->count(2)->create();

        $outcomes->first()->delete();

        $this->assertSame(1, $institution->trustScore()->first()->eligible_case_count);
        $this->assertSame('outcome_deleted', TrustScoreAuditLog::latest('id')->value('reason'));
    }

    public function test_stored_score_matches_its_contribution_records(): void
    {
        $institution = $this->institution();
        VerifiedCaseOutcome::factory()->for($institution)->count(3)->resolved()->respondedIn(5)->create();
        VerifiedCaseOutcome::factory()->for($institution)->count(2)->partiallyResolved()->respondedIn(40)->create();
        VerifiedCaseOutcome::factory()->for($institution)->unresolved()->create();

        $score = $institution->trustScore()->first();
        $contributions = $score->contributions;

        $o = config('trust.outcome');
        $r = config('trust.responsiveness');
        $w = config('trust.weights');

        $withResponse = $contributions->whereNotNull('response_points');
        $outcomeScore = round(($o['prior_weight'] * $o['prior_mean'] + $contributions->sum('outcome_points')) / ($o['prior_weight'] + $contributions->count()), 2);
        $responseScore = round(($r['prior_weight'] * $r['prior_mean'] + $withResponse->sum('response_points')) / ($r['prior_weight'] + $withResponse->count()), 2);

        $this->assertSame($score->eligible_case_count, $contributions->count());
        $this->assertSame($outcomeScore, $score->outcome_score);
        $this->assertSame($responseScore, $score->responsiveness_score);
        $this->assertSame(round($w['outcome'] * $outcomeScore + $w['responsiveness'] * $responseScore, 2), $score->score);
        $this->assertTrue($contributions->every(fn ($c) => $c->calculation_version === $score->calculation_version));
    }

    public function test_recalculate_command_runs_for_all_institutions(): void
    {
        Institution::factory()->count(3)->create();

        $this->artisan('trust:recalculate', ['--all' => true])
            ->expectsOutputToContain('Recalculated 3 institution(s).')
            ->assertSuccessful();

        $this->assertSame(3, TrustScoreAuditLog::where('reason', 'console_all')->count());
    }
}
