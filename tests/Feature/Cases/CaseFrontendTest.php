<?php

namespace Tests\Feature\Cases;

use App\Enums\CaseStage;
use App\Enums\ReportStatus;
use App\Models\AdminAuditEvent;
use App\Models\Report;
use App\Models\User;
use App\Services\AdminReportLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CaseFrontendTest extends TestCase
{
    use RefreshDatabase;

    private function submitted(ReportStatus $status = ReportStatus::Submitted): Report
    {
        return Report::factory()->submitted()->create(['status' => $status])->fresh();
    }

    public function test_case_page_requires_the_authenticated_citizen_owner_and_a_submitted_report(): void
    {
        $report = $this->submitted();
        $url = route('reports.case', $report);
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden()->assertDontSee($report->title);
        $this->actingAs(User::factory()->admin()->create())->get($url)->assertForbidden();
        $this->actingAs($report->user)->get($url)->assertOk()->assertSee('data-case-page', false)
            ->assertSee($report->reference)->assertSee($report->title);
        $draft = Report::factory()->for($report->user)->draft()->create();
        $this->assertContains($this->get(route('reports.case', $draft))->status(), [403, 404]);
        $this->get('/reports/'.$report->reference.'/case')->assertNotFound();
    }

    public function test_dashboard_my_reports_and_report_details_link_only_genuine_submissions_and_keep_offline_controls(): void
    {
        $owner = User::factory()->create();
        $draft = Report::factory()->for($owner)->draft()->create();
        $report = Report::factory()->for($owner)->submitted()->create();
        $this->actingAs($owner);
        foreach (['dashboard', 'reports.index'] as $route) {
            $this->get(route($route))->assertOk()
                ->assertSee(route('reports.case', $report), false)
                ->assertDontSee(route('reports.case', $draft), false)
                ->assertSee('data-offline-recovery-link', false);
        }
        $this->get(route('reports.show', $report))->assertOk()
            ->assertSee(route('reports.case', $report), false)
            ->assertSee(route('evidence.index', $report), false);
        $this->get(route('reports.create'))->assertOk()->assertSee('data-simple-offline-link', false);
    }

    public function test_new_case_interface_keys_match_and_the_page_renders_in_both_languages(): void
    {
        $english = Arr::dot(require lang_path('en/cases.php'));
        $bangla = Arr::dot(require lang_path('bn/cases.php'));
        $this->assertSame(array_keys($english), array_keys($bangla));
        $report = $this->submitted(ReportStatus::Verified);
        foreach (['en', 'bn'] as $locale) {
            $this->actingAs($report->user)->withSession(['locale' => $locale])
                ->get(route('reports.case', $report))->assertOk()
                ->assertSee('<html lang="'.$locale.'">', false)
                ->assertSee(__('cases.ui.follow_up_heading', [], $locale))
                ->assertSee(__('cases.ui.history_heading', [], $locale))
                ->assertSee(__('cases.stages.under_investigation', [], $locale))
                ->assertSee($report->title)
                ->assertDontSee('cases.ui.')->assertDontSee('cases.stages.')
                ->assertSee('data-case-follow-up-form', false)
                ->assertSee('name="content"', false)
                ->assertDontSee('type="file"', false);
        }
    }

    public function test_real_progress_history_does_not_mark_an_unrecorded_investigation_as_completed(): void
    {
        $report = $this->submitted(ReportStatus::ActionTaken);
        $admin = User::factory()->admin()->create();
        foreach ([['under_review', 'verified'], ['verified', 'action_taken']] as [$from, $to]) {
            $report->statusHistories()->create([
                'changed_by' => $admin->id, 'from_status' => $from, 'to_status' => $to,
                'note' => 'Fictional real stage update '.$to, 'created_at' => now()->subHour(),
            ]);
        }
        $response = $this->actingAs($report->user)->get(route('reports.case', $report))->assertOk();
        $this->assertMatchesRegularExpression('/data-stage="under_investigation"\s+data-state="unrecorded"/', $response->getContent());
        $response->assertSee('Fictional real stage update verified')
            ->assertSee('Fictional real stage update action_taken');
        $this->assertDatabaseCount('report_status_histories', 2);
        $this->assertDatabaseCount('admin_audit_events', 0);
    }

    public static function restrictedCases(): array
    {
        return ['closed' => ['closed'], 'rejected' => ['rejected']];
    }

    #[DataProvider('restrictedCases')]
    public function test_terminal_cases_explain_follow_up_restrictions_without_an_active_form(string $status): void
    {
        $report = $this->submitted(ReportStatus::from($status));
        foreach (['en', 'bn'] as $locale) {
            $this->actingAs($report->user)->withSession(['locale' => $locale])->get(route('reports.case', $report))
                ->assertOk()->assertSee(__('cases.ui.follow_up_unavailable', [], $locale))
                ->assertSee('data-case-follow-up-unavailable', false)
                ->assertDontSee('data-case-follow-up-form', false);
        }
    }

    public function test_missing_history_and_follow_ups_have_localized_empty_states(): void
    {
        $report = $this->submitted(ReportStatus::Verified);
        $report->forceFill(['submitted_at' => null])->save();
        foreach (['en', 'bn'] as $locale) {
            $this->actingAs($report->user)->withSession(['locale' => $locale])->get(route('reports.case', $report))
                ->assertOk()->assertSee(__('cases.ui.history_empty', [], $locale))
                ->assertSee('data-case-timeline', false)->assertDontSee('data-case-event', false);
        }
        $open = $this->submitted();
        $this->actingAs($open->user)->get(route('reports.case', $open))->assertOk()
            ->assertSee('data-case-follow-up-empty', false);
    }

    public function test_html_follow_up_validation_preserves_text_and_identity_then_redirects_to_real_saved_history(): void
    {
        $report = $this->submitted();
        $original = $report->getRawOriginal();
        $url = route('reports.case', $report);
        $key = (string) Str::uuid();
        $this->actingAs($report->user)->from($url)->post(route('reports.follow-ups.store', $report), [
            'content' => 'short', 'idempotency_key' => $key,
        ])->assertRedirect($url)->assertSessionHasErrors('content')
            ->assertSessionHasInput('content', 'short')->assertSessionHasInput('idempotency_key', $key);
        $this->get($url)->assertOk()->assertSee('short')->assertSee($key, false);
        $content = 'Fictional citizen-written supporting information kept in its original language.';
        $this->post(route('reports.follow-ups.store', $report), [
            'content' => $content, 'idempotency_key' => $key,
        ])->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee($content);
        $this->post(route('reports.follow-ups.store', $report), [
            'content' => $content, 'idempotency_key' => $key,
        ])->assertRedirect($url);
        $this->assertDatabaseCount('report_follow_ups', 1);
        $this->assertSame($original, $report->fresh()->getRawOriginal());
        $this->assertDatabaseCount('public_case_summaries', 0);
    }

    public function test_admin_stage_form_is_confirmed_and_private_notes_never_reach_citizen_pages(): void
    {
        $report = $this->submitted(ReportStatus::Verified);
        $admin = User::factory()->admin()->create();
        $revision = app(AdminReportLifecycleService::class)->caseRevision($report);
        $payload = [
            'case_stage' => 'under_investigation', 'revision' => $revision,
            'explanation' => 'Fictional explanation for the citizen to read.',
            'private_notes' => 'PRIVATE-PART2-REVIEWER-NOTE-56179',
        ];
        $url = route('admin.reports.show', $report);
        $this->actingAs($admin)->get($url)->assertOk()
            ->assertSee('data-case-stage-form', false)->assertSee('name="explanation"', false)
            ->assertSee('name="private_notes"', false)->assertSee('name="confirmed"', false)
            ->assertDontSee('name="lifecycle_revision"', false);
        $this->from($url)->post(route('admin.reports.case-stage', $report), $payload)
            ->assertRedirect($url)->assertSessionHasErrors('confirmed');
        $this->assertDatabaseCount('admin_audit_events', 0);
        $this->post(route('admin.reports.case-stage', $report), [...$payload, 'confirmed' => '1'])
            ->assertRedirect();
        $this->assertSame(CaseStage::UnderInvestigation, $report->fresh()->case_stage);
        $this->get($url)->assertOk()->assertSee($payload['private_notes'])->assertSee($payload['explanation']);
        $this->actingAs($report->user)->get(route('reports.case', $report))->assertOk()
            ->assertSee($payload['explanation'])->assertDontSee($payload['private_notes']);
        $this->get(route('reports.show', $report))->assertOk()->assertDontSee($payload['private_notes']);
        $this->assertDatabaseCount('public_case_summaries', 0);
        $this->assertDatabaseCount('report_follow_ups', 0);
        $this->assertSame(1, AdminAuditEvent::query()->where('action', 'case.stage_changed')->count());
    }

    public function test_malformed_array_input_does_not_break_the_preserved_follow_up_form(): void
    {
        $report = $this->submitted();
        $url = route('reports.case', $report);
        $this->actingAs($report->user)->from($url)->post(route('reports.follow-ups.store', $report), [
            'content' => ['unexpected-array-content'], 'idempotency_key' => ['unexpected-array-key'],
        ])->assertRedirect($url)->assertSessionHasErrors(['content', 'idempotency_key']);
        $this->get($url)->assertOk()->assertSee('data-case-follow-up-form', false)
            ->assertDontSee('unexpected-array-content')->assertDontSee('unexpected-array-key');
        $this->assertDatabaseCount('report_follow_ups', 0);
    }
}
