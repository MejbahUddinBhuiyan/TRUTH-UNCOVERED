<?php

namespace Tests\Feature\Reports;

use App\Enums\CaseStage;
use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportDetailsGuidanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_open_report_details_explain_follow_ups_in_both_languages_without_internal_integration_copy(): void
    {
        $report = Report::factory()->submitted()->create();

        foreach (['en', 'bn'] as $locale) {
            $this->actingAs($report->user)->withSession(['locale' => $locale])
                ->get(route('reports.show', $report))->assertOk()
                ->assertSee(__('report_making.details.track_case_notice', [], $locale))
                ->assertSee(__('report_making.details.locked_notice', [], $locale))
                ->assertSee($report->reference)
                ->assertSee(route('reports.case', $report), false)
                ->assertSee(route('evidence.index', $report), false)
                ->assertDontSee(__('report_making.details.track_case_history', [], $locale))
                ->assertDontSee('Future Module')->assertDontSee('UUID')
                ->assertDontSee('synchronization integrate');
        }
    }

    public static function terminalCases(): array
    {
        return [
            'closed status' => [ReportStatus::Closed, null],
            'rejected status' => [ReportStatus::Rejected, null],
            'closed lifecycle stage' => [ReportStatus::Verified, CaseStage::Closed],
        ];
    }

    #[DataProvider('terminalCases')]
    public function test_terminal_details_offer_existing_history_without_inviting_new_information(ReportStatus $status, ?CaseStage $stage): void
    {
        $report = Report::factory()->submitted()->create(['status' => $status, 'case_stage' => $stage]);

        foreach (['en', 'bn'] as $locale) {
            $this->actingAs($report->user)->withSession(['locale' => $locale])
                ->get(route('reports.show', $report))->assertOk()
                ->assertSee(__('report_making.details.track_case_history', [], $locale))
                ->assertDontSee(__('report_making.details.track_case_notice', [], $locale))
                ->assertSee(route('reports.case', $report), false)
                ->assertSee($report->reference);
        }
    }

    public function test_drafts_and_incomplete_legacy_submissions_do_not_invite_follow_ups(): void
    {
        $owner = User::factory()->create();
        $reports = [
            Report::factory()->for($owner)->draft()->create(),
            Report::factory()->for($owner)->submitted()->create(['submitted_at' => null]),
            Report::factory()->for($owner)->submitted()->create(['reference' => null]),
        ];

        foreach (['en', 'bn'] as $locale) {
            foreach ($reports as $report) {
                $this->actingAs($owner)->withSession(['locale' => $locale])
                    ->get(route('reports.show', $report))->assertOk()
                    ->assertDontSee(__('report_making.details.track_case_notice', [], $locale))
                    ->assertDontSee(__('report_making.details.track_case_history', [], $locale))
                    ->assertDontSee('data-track-case', false);
            }
        }
    }

    public function test_case_guidance_respects_citizen_authorization(): void
    {
        $report = Report::factory()->submitted()->create();

        $this->actingAs(User::factory()->create())->get(route('reports.show', $report))->assertForbidden();
        foreach (['en', 'bn'] as $locale) {
            $this->actingAs(User::factory()->admin()->create())->withSession(['locale' => $locale])
                ->get(route('reports.show', $report))->assertOk()
                ->assertDontSee(__('report_making.details.track_case_notice', [], $locale))
                ->assertDontSee('data-track-case', false);
        }
    }
}
