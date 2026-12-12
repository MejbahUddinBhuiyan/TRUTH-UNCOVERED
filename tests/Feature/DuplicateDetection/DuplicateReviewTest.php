<?php

namespace Tests\Feature\DuplicateDetection;

use App\Enums\ReportStatus;
use App\Jobs\DetectDuplicateReportsJob;
use App\Models\DuplicateDetectionRun;
use App\Models\DuplicateReportLink;
use App\Models\DuplicateReportMatch;
use App\Models\DuplicateReviewEvent;
use App\Models\PublicCaseSummary;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DuplicateReviewTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function pair(array $reportA = [], array $reportB = []): DuplicateReportMatch
    {
        $a = Report::factory()->submitted()->create($reportA + ['title' => 'Road damage near fictional market']);
        $b = Report::factory()->submitted()->create($reportB + ['title' => 'Dangerous pothole beside market']);

        return DuplicateReportMatch::factory()->forReports($a, $b)->create();
    }

    // ---- access control ----

    public function test_guests_are_redirected_to_login_for_every_duplicate_route(): void
    {
        $m = $this->pair();
        $run = DuplicateDetectionRun::factory()->failed()->create();

        $this->get(route('duplicates.index'))->assertRedirect(route('login'));
        $this->get(route('duplicates.status'))->assertRedirect(route('login'));
        $this->get(route('duplicates.show', $m->id))->assertRedirect(route('login'));
        $this->post(route('duplicates.decide', $m->id), ['decision' => 'dismiss', 'note' => 'long enough note'])->assertRedirect(route('login'));
        $this->post(route('duplicates.retry', $run->id))->assertRedirect(route('login'));
    }

    public function test_ordinary_citizens_get_403_everywhere_and_nothing_changes(): void
    {
        $citizen = User::factory()->create();
        $m = $this->pair();
        $run = DuplicateDetectionRun::factory()->failed()->create();

        $this->actingAs($citizen)->get(route('duplicates.index'))->assertForbidden();
        $this->actingAs($citizen)->get(route('duplicates.status'))->assertForbidden();
        $this->actingAs($citizen)->get(route('duplicates.show', $m->id))->assertForbidden();
        $this->actingAs($citizen)->post(route('duplicates.decide', $m->id), ['decision' => 'confirm', 'note' => 'I am not an admin!!'])->assertForbidden();
        $this->actingAs($citizen)->post(route('duplicates.retry', $run->id))->assertForbidden();

        $this->assertSame('pending_review', $m->fresh()->review_status);
        $this->assertSame('failed', $run->fresh()->processing_status);
        $this->assertSame(0, DuplicateReviewEvent::count());
    }

    public function test_reporters_cannot_see_duplicate_info_about_their_own_report(): void
    {
        $m = $this->pair();
        $owner = $m->reportA->user;

        $this->actingAs($owner)->get(route('duplicates.show', $m->id))->assertForbidden();
    }

    // ---- dashboard ----

    public function test_admin_sees_dashboard_statistics_and_suggestions(): void
    {
        $this->pair();
        DuplicateDetectionRun::factory()->completed()->create();
        DuplicateDetectionRun::factory()->failed()->create();

        $this->actingAs($this->admin())->get(route('duplicates.index'))
            ->assertOk()
            ->assertSee('Duplicate Report Detection')
            ->assertSee('Road damage near fictional market')
            ->assertSee('Dangerous pothole beside market')
            ->assertSee('89%')
            ->assertSee('Compare reports');
    }

    public function test_filters_narrow_the_list(): void
    {
        $high = $this->pair(['title' => 'Alpha unique title']);
        $high->update(['overall_similarity' => 0.95]);
        $low = $this->pair(['title' => 'Beta unique title']);
        $low->update(['overall_similarity' => 0.72, 'review_status' => 'dismissed']);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('duplicates.index', ['min' => 90]))
            ->assertSee('Alpha unique title')->assertDontSee('Beta unique title');

        $this->actingAs($admin)->get(route('duplicates.index', ['status' => 'dismissed']))
            ->assertSee('Beta unique title')->assertDontSee('Alpha unique title');

        $this->actingAs($admin)->get(route('duplicates.index', ['q' => 'Alpha']))
            ->assertSee('Alpha unique title')->assertDontSee('Beta unique title');

        $this->actingAs($admin)->get(route('duplicates.index', ['status' => 'bogus']))
            ->assertSessionHasErrors('status');
    }

    public function test_empty_state_is_shown(): void
    {
        $this->actingAs($this->admin())->get(route('duplicates.index'))
            ->assertOk()->assertSee('No suggestions found');
    }

    // ---- compare page ----

    public function test_admin_can_compare_two_reports_side_by_side(): void
    {
        $m = $this->pair();

        $this->actingAs($this->admin())->get(route('duplicates.show', $m->id))
            ->assertOk()
            ->assertSee('Original report')
            ->assertSee('Potential duplicate report')
            ->assertSee('Semantic text similarity')
            ->assertSee('Why this was suggested')
            ->assertSee('Similar report description.')
            ->assertSee('Confirm &amp; link duplicate', false);
    }

    public function test_untrusted_report_text_is_escaped_on_every_page(): void
    {
        $payload = '<script>alert("x")</script>';
        $m = $this->pair(['title' => $payload, 'description' => '<img src=x onerror=alert(1)>']);
        $admin = $this->admin();

        $show = $this->actingAs($admin)->get(route('duplicates.show', $m->id));
        $show->assertOk()->assertDontSee($payload, false)->assertDontSee('<img src=x onerror', false)->assertSee('&lt;script&gt;', false);

        $this->actingAs($admin)->get(route('duplicates.index'))->assertDontSee($payload, false);
    }

    public function test_unknown_or_tampered_ids_return_404(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('duplicates.show', 999999))->assertNotFound();
        $this->actingAs($admin)->get('/admin/duplicates/abc')->assertNotFound();
        $this->actingAs($admin)->post('/admin/duplicates/999999/decision', ['decision' => 'dismiss', 'note' => 'long enough note'])->assertNotFound();
    }

    public function test_sql_injection_attempt_in_search_is_harmless(): void
    {
        $this->pair();

        $this->actingAs($this->admin())
            ->get(route('duplicates.index', ['q' => "' OR 1=1; DROP TABLE reports; --"]))
            ->assertOk()->assertSee('No suggestions found');

        $this->assertGreaterThan(0, Report::count());
    }

    // ---- decisions ----

    public function test_confirming_links_the_pair_audits_it_and_preserves_everything(): void
    {
        $m = $this->pair();
        $admin = $this->admin();
        $statusA = $m->reportA->status;
        $reportCount = Report::count();

        $this->actingAs($admin)->post(route('duplicates.decide', $m->id), [
            'decision' => 'confirm', 'note' => 'Same road, same day, same damage.',
        ])->assertRedirect(route('duplicates.show', $m->id));

        $m->refresh();
        $this->assertSame('confirmed_duplicate', $m->review_status);
        $this->assertSame($admin->id, $m->reviewed_by);
        $this->assertNotNull($m->reviewed_at);
        $this->assertSame('Same road, same day, same damage.', $m->review_note);

        $link = DuplicateReportLink::firstOrFail();
        $this->assertSame($m->report_a_id, $link->report_a_id);
        $this->assertSame($admin->id, $link->linked_by);

        $event = DuplicateReviewEvent::firstOrFail();
        $this->assertSame('confirmed', $event->action);
        $this->assertSame('pending_review', $event->from_status);
        $this->assertSame('confirmed_duplicate', $event->to_status);

        // Reports untouched: no merge, delete, publish, reject or status change.
        $this->assertSame($reportCount, Report::count());
        $this->assertSame($statusA, $m->reportA->fresh()->status);
        $this->assertSame(ReportStatus::Submitted, $m->reportB->fresh()->status);
        $this->assertSame(0, PublicCaseSummary::count());
        $this->assertNull($m->reportA->fresh()->deleted_at);
    }

    public function test_dismissing_records_reason_and_is_not_restored_by_reanalysis(): void
    {
        $m = $this->pair();
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('duplicates.decide', $m->id), [
            'decision' => 'dismiss', 'note' => 'Different potholes on the same road.',
        ])->assertRedirect();

        $m->refresh();
        $this->assertSame('dismissed', $m->review_status);
        $this->assertSame('Different potholes on the same road.', $m->review_note);
        $this->assertSame(0, DuplicateReportLink::count());
        $this->assertSame('dismissed', DuplicateReviewEvent::first()->to_status);
    }

    public function test_final_decisions_require_a_reason_of_at_least_ten_characters(): void
    {
        $m = $this->pair();
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('duplicates.decide', $m->id), ['decision' => 'confirm'])
            ->assertSessionHasErrors('note');
        $this->actingAs($admin)->post(route('duplicates.decide', $m->id), ['decision' => 'dismiss', 'note' => 'short'])
            ->assertSessionHasErrors('note');
        $this->actingAs($admin)->post(route('duplicates.decide', $m->id), ['decision' => 'merge-everything', 'note' => 'long enough note'])
            ->assertSessionHasErrors('decision');

        $this->assertSame('pending_review', $m->fresh()->review_status);
        $this->assertSame(0, DuplicateReviewEvent::count());
    }

    public function test_leave_pending_logs_a_note_but_keeps_the_pair_pending(): void
    {
        $m = $this->pair();

        $this->actingAs($this->admin())->post(route('duplicates.decide', $m->id), ['decision' => 'keep_pending'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('pending_review', $m->fresh()->review_status);
        $this->assertSame('left_pending', DuplicateReviewEvent::firstOrFail()->action);
    }

    public function test_a_second_admin_cannot_overwrite_an_earlier_decision(): void
    {
        $m = $this->pair();
        $first = $this->admin();
        $second = $this->admin();

        $this->actingAs($first)->post(route('duplicates.decide', $m->id), ['decision' => 'confirm', 'note' => 'Confirmed by the first admin.']);
        $this->actingAs($second)->post(route('duplicates.decide', $m->id), ['decision' => 'dismiss', 'note' => 'Dismissed by the second admin.'])
            ->assertSessionHasErrors('decision');
        // Double confirmation of the same pair is also blocked.
        $this->actingAs($first)->post(route('duplicates.decide', $m->id), ['decision' => 'confirm', 'note' => 'Confirming a second time.'])
            ->assertSessionHasErrors('decision');

        $m->refresh();
        $this->assertSame('confirmed_duplicate', $m->review_status);
        $this->assertSame($first->id, $m->reviewed_by);
        $this->assertSame(1, DuplicateReportLink::count());
        $this->assertSame(1, DuplicateReviewEvent::count());
    }

    public function test_decision_page_shows_review_history_after_deciding(): void
    {
        $m = $this->pair();
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('duplicates.decide', $m->id), ['decision' => 'dismiss', 'note' => 'Not the same incident at all.']);

        $this->actingAs($admin)->get(route('duplicates.show', $m->id))
            ->assertOk()->assertSee('Not the same incident at all.')->assertSee($admin->name);
    }

    // ---- status page ----

    public function test_status_page_shows_failures_without_leaking_secrets_and_allows_retry(): void
    {
        config(['duplicate_detection.service.key' => 'super-secret-key']);
        Queue::fake();
        $run = DuplicateDetectionRun::factory()->failed('AI_UNAVAILABLE')->create();
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('duplicates.status'))
            ->assertOk()->assertSee('The AI service is unavailable')->assertSee('Retry analysis')
            ->assertDontSee('super-secret-key')->assertDontSee('Stack trace');

        $this->actingAs($admin)->post(route('duplicates.retry', $run->id))->assertRedirect();
        $this->assertSame('pending', $run->fresh()->processing_status);
        Queue::assertPushed(DetectDuplicateReportsJob::class);
    }

    public function test_only_failed_runs_can_be_retried(): void
    {
        Queue::fake();
        $run = DuplicateDetectionRun::factory()->completed()->create();

        $this->actingAs($this->admin())->post(route('duplicates.retry', $run->id))
            ->assertRedirect()->assertSessionHas('status', 'Only failed analyses can be retried.');

        Queue::assertNothingPushed();
    }

    // ---- bilingual ----

    public function test_bangla_interface_renders_for_the_dashboard_compare_and_status_pages(): void
    {
        $m = $this->pair();
        $admin = $this->admin();
        $session = ['locale' => 'bn'];

        $this->actingAs($admin)->withSession($session)->get(route('duplicates.index'))
            ->assertOk()->assertSee('ডুপ্লিকেট রিপোর্ট শনাক্তকরণ')->assertSee('রিপোর্ট তুলনা করুন')->assertDontSee('Compare reports');

        $this->actingAs($admin)->withSession($session)->get(route('duplicates.show', $m->id))
            ->assertOk()->assertSee('সম্ভাব্য ডুপ্লিকেট রিপোর্ট')->assertSee('রিপোর্টের বিবরণ একই রকম।');

        $this->actingAs($admin)->withSession($session)->get(route('duplicates.status'))
            ->assertOk()->assertSee('শনাক্তকরণের অবস্থা');
    }
}
