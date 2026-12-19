<?php

namespace Tests\Feature\Admin;

use App\Enums\ReportStatus;
use App\Models\AdminAuditEvent;
use App\Models\EvidenceItem;
use App\Models\PublicationReview;
use App\Models\PublicCaseSummary;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function report(string $status = 'submitted', array $attributes = []): Report
    {
        return Report::factory()->submitted()->create(['status' => $status, ...$attributes]);
    }

    private function review(Report $report, array $attributes = []): PublicationReview
    {
        $review = new PublicationReview;
        $review->forceFill(['report_id' => $report->id, ...$attributes])->save();

        return $review;
    }

    private function event(Report $report, User $actor, string $action, array $attributes = []): AdminAuditEvent
    {
        return AdminAuditEvent::create([
            'report_id' => $report->id, 'actor_id' => $actor->id, 'action' => $action,
            'subject_type' => 'report', 'subject_id' => $report->uuid, 'subject_reference' => $report->reference,
            'previous_state' => ['approval_status' => 'pending'],
            'new_state' => ['approval_status' => 'approved'],
            'reason' => 'A fictional administrator publication decision.', 'created_at' => now(),
            ...$attributes,
        ]);
    }

    public function test_guests_and_citizens_cannot_view_the_administrator_dashboard(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_counts_come_from_non_draft_non_deleted_reports_and_cards_link_to_real_filters(): void
    {
        $admin = User::factory()->admin()->create();
        $reports = [];
        foreach (ReportStatus::cases() as $status) {
            if ($status !== ReportStatus::Draft) {
                $reports[$status->value] = $this->report($status->value);
            }
        }
        $draft = Report::factory()->draft()->create(['title' => 'PRIVATE-DRAFT-DASHBOARD']);
        $deleted = $this->report('verified', ['title' => 'DELETED-REPORT-DASHBOARD']);
        $deleted->delete();
        EvidenceItem::factory()->forReport($reports['submitted'])->count(3)->create();
        EvidenceItem::factory()->forReport($reports['closed'])->create();
        EvidenceItem::factory()->forReport($draft)->create();
        EvidenceItem::factory()->forReport($deleted)->create();
        $removedEvidence = EvidenceItem::factory()->forReport($reports['verified'])->create();
        $removedEvidence->delete();
        $this->review($reports['closed'], ['approval_status' => 'approved']);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertDontSee($draft->title)->assertDontSee($deleted->title);
        $stats = $response->viewData('stats');
        $this->assertSame(7, $stats['total_reports']);
        foreach (['pending', 'under_review', 'needs_info', 'verified', 'action_taken', 'closed', 'rejected'] as $key) {
            $this->assertSame(1, $stats[$key]);
        }
        $this->assertSame(2, $stats['evidence_reports']);
        $this->assertSame(2, $stats['publication_pending']);
        foreach (['submitted', 'under_review', 'needs_info', 'verified', 'action_taken', 'closed', 'rejected'] as $status) {
            $response->assertSee('href="'.route('admin.reports.index', ['status' => $status]).'"', false);
        }
        $response->assertSee('href="'.route('admin.evidence.index').'"', false)
            ->assertSee('href="'.route('admin.publication.index', ['state' => 'awaiting']).'"', false);
    }

    public function test_pending_publication_count_uses_the_shared_awaiting_state_rules(): void
    {
        $this->report('verified'); // Eligible and no review yet.
        $pending = $this->report('action_taken');
        $this->review($pending);
        $approved = $this->report('closed');
        $this->review($approved, ['approval_status' => 'approved']);
        $rejected = $this->report('verified');
        $this->review($rejected, ['approval_status' => 'rejected']);
        $revoked = $this->report('verified');
        $this->review($revoked, ['revoked_at' => now()]);
        $published = $this->report('verified');
        $this->review($published);
        PublicCaseSummary::create([
            'reference' => $published->reference, 'title' => 'Fictional public summary',
            'summary' => 'A fictional public summary already visible.', 'category' => 'Hazard', 'division' => 'Dhaka',
            'approval_status' => 'approved', 'visibility' => 'published', 'published_at' => now(),
        ]);
        $this->report('under_review'); // Not yet publication eligible.
        $draft = Report::factory()->draft()->create();
        $this->review($draft);
        $deleted = $this->report('verified');
        $deleted->delete();

        $response = $this->actingAs(User::factory()->admin()->create())->get(route('admin.dashboard'))->assertOk();
        $this->assertSame(2, $response->viewData('stats')['publication_pending']);
        $queue = $this->get(route('admin.publication.index', ['state' => 'awaiting']))->assertOk();
        $this->assertSame($queue->viewData('reports')->total(), $response->viewData('stats')['publication_pending']);
    }

    public function test_recent_submissions_and_recent_updates_have_independent_order_limits_and_safe_links(): void
    {
        $newSubmission = $this->report('submitted', ['submitted_at' => now()->subDay(), 'updated_at' => now()->subDays(2)]);
        $oldSubmission = $this->report('under_review', ['submitted_at' => now()->subDays(20), 'updated_at' => now()->subHour()]);
        $latestUpdate = $this->report('needs_info', ['submitted_at' => now()->subDays(10), 'updated_at' => now()]);
        Report::factory()->submitted()->count(8)->create(['submitted_at' => now()->subDays(5), 'updated_at' => now()->subDays(5)]);
        $draft = Report::factory()->draft()->create(['updated_at' => now()->addDay(), 'title' => 'PRIVATE-LATEST-DRAFT']);
        $deleted = $this->report('verified', ['submitted_at' => now()->addDay(), 'updated_at' => now()->addDay(), 'title' => 'DELETED-LATEST-REPORT']);
        $deleted->delete();

        $response = $this->actingAs(User::factory()->admin()->create())->get(route('admin.dashboard'))->assertOk();
        $recent = $response->viewData('recentReports');
        $updated = $response->viewData('recentUpdatedReports');
        $this->assertCount(8, $recent);
        $this->assertCount(6, $updated);
        $this->assertSame($newSubmission->id, $recent->first()->id);
        $this->assertFalse($recent->contains('id', $oldSubmission->id));
        $this->assertSame([$latestUpdate->id, $oldSubmission->id, $newSubmission->id], $updated->take(3)->pluck('id')->all());
        foreach ([$recent, $updated] as $list) {
            $this->assertFalse($list->contains('id', $draft->id));
            $this->assertFalse($list->contains('id', $deleted->id));
        }
        $response->assertSee('href="'.route('admin.reports.show', $newSubmission).'"', false)
            ->assertSee('href="'.route('admin.reports.show', $latestUpdate).'"', false)
            ->assertDontSee($draft->title)->assertDontSee($deleted->title);
    }

    public function test_recent_decisions_reuse_existing_histories_and_publication_events_in_order(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->report('verified', ['description' => 'PRIVATE-RAW-DESCRIPTION-DASHBOARD']);
        $report->statusHistories()->create([
            'changed_by' => $admin->id, 'from_status' => 'under_review', 'to_status' => 'verified',
            'note' => 'Fictional internal verification decision.', 'created_at' => now()->subHours(2),
        ]);
        $this->event($report, $admin, 'publication.approved', ['created_at' => now()->subHour()]);
        $latest = $this->event($report, $admin, 'publication.published', ['created_at' => now()]);
        for ($index = 0; $index < 6; $index++) {
            $this->event($report, $admin, 'publication.draft_saved', ['created_at' => now()->subDays($index + 1)]);
        }
        $draft = Report::factory()->draft()->create();
        $this->event($draft, $admin, 'publication.approved', ['reason' => 'PRIVATE-DRAFT-AUDIT-DASHBOARD', 'created_at' => now()->addHour()]);
        $deleted = $this->report('verified');
        $this->event($deleted, $admin, 'publication.approved', ['reason' => 'DELETED-REPORT-AUDIT-DASHBOARD', 'created_at' => now()->addHour()]);
        $deleted->delete();
        $item = EvidenceItem::factory()->forReport($report)->create();

        $response = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $decisions = $response->viewData('recentDecisions');
        $this->assertCount(6, $decisions);
        $this->assertSame('publication.published', $decisions->first()->action);
        $this->assertSame($latest->id, $decisions->first()->event_id);
        $this->assertSame(['publication.published', 'publication.approved', 'report.verified'], $decisions->take(3)->pluck('action')->all());
        $this->assertSame(['status' => 'verified'], $decisions->get(2)->new_state);
        $response->assertSee(__('admin.audit.actions.report.verified'))
            ->assertSee(__('admin.audit.actions.publication.published'))
            ->assertDontSee('PRIVATE-RAW-DESCRIPTION-DASHBOARD')
            ->assertDontSee('PRIVATE-DRAFT-AUDIT-DASHBOARD')
            ->assertDontSee('DELETED-REPORT-AUDIT-DASHBOARD')
            ->assertDontSee($item->wrapped_key)->assertDontSee($item->storage_key);
    }

    public function test_empty_dashboard_and_new_sections_support_both_languages(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        foreach (['en', 'bn'] as $locale) {
            $response = $this->withSession(['locale' => $locale])->get(route('admin.dashboard'))->assertOk()
                ->assertSee('<html lang="'.$locale.'">', false)
                ->assertDontSee('admin.dashboard.', false);
            foreach ($response->viewData('stats') as $count) {
                $this->assertSame(0, $count);
            }
            $this->assertCount(0, $response->viewData('recentReports'));
            $this->assertCount(0, $response->viewData('recentUpdatedReports'));
            $this->assertCount(0, $response->viewData('recentDecisions'));
        }
    }

    public function test_dashboard_query_count_does_not_grow_with_each_report_or_decision(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->report('verified');
        EvidenceItem::factory()->forReport($report)->create();
        $this->review($report);
        $this->event($report, $admin, 'publication.draft_saved');
        $this->actingAs($admin);
        $countQueries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $this->get(route('admin.dashboard'))->assertOk();

                return collect(DB::getQueryLog())->filter(fn ($query) => str_starts_with(strtolower(ltrim($query['query'])), 'select'))->count();
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        };
        $small = $countQueries();
        foreach (range(1, 18) as $number) {
            $another = $this->report('verified');
            EvidenceItem::factory()->forReport($another)->create();
            $this->review($another);
            $this->event($another, $admin, 'publication.draft_saved');
        }
        $large = $countQueries();
        $this->assertLessThanOrEqual($small + 1, $large);
        $this->assertLessThanOrEqual(16, $large);
    }
}
