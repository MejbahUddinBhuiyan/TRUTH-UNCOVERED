<?php

namespace Tests\Feature\Admin;

use App\Enums\EvidenceAccessAction;
use App\Models\AdminAuditEvent;
use App\Models\EvidenceAccessLog;
use App\Models\EvidenceItem;
use App\Models\Institution;
use App\Models\Report;
use App\Models\ReportStatusHistory;
use App\Models\TrustScoreAuditLog;
use App\Models\User;
use App\Services\AdminAuditLogQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    private function event(User $actor, array $attributes = []): AdminAuditEvent
    {
        return AdminAuditEvent::create(array_replace([
            'actor_id' => $actor->id,
            'report_id' => null,
            'action' => 'publication.approved',
            'subject_type' => 'report',
            'subject_id' => (string) Str::uuid(),
            'subject_reference' => 'TU-AUDIT-'.Str::upper(Str::random(8)),
            'previous_state' => ['approval_status' => 'pending'],
            'new_state' => ['approval_status' => 'approved', 'privacy_cleared' => true],
            'reason' => 'Fictional publication review explanation.',
            'created_at' => now(),
        ], $attributes));
    }

    private function history(Report $report, ?User $actor, array $attributes = []): ReportStatusHistory
    {
        return $report->statusHistories()->create(array_replace([
            'changed_by' => $actor?->id,
            'from_status' => 'under_review',
            'to_status' => 'verified',
            'note' => 'Fictional administrative assessment explanation.',
            'created_at' => now(),
        ], $attributes));
    }

    public function test_guests_and_citizens_cannot_access_audit_logs(): void
    {
        $this->get(route('admin.audit.index'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('admin.audit.index'))->assertForbidden();
    }

    public function test_all_existing_sources_are_combined_without_copying_audit_records(): void
    {
        $administrator = User::factory()->admin()->create();
        $report = Report::factory()->submitted()->create(['status' => 'verified']);
        $this->history($report, $administrator);
        $evidence = EvidenceItem::factory()->forReport($report)->create();
        EvidenceAccessLog::create([
            'evidence_item_id' => $evidence->id, 'user_id' => $administrator->id,
            'action' => EvidenceAccessAction::Previewed, 'channel' => 'web',
        ]);
        $institution = Institution::factory()->create();
        TrustScoreAuditLog::create([
            'institution_id' => $institution->id, 'triggered_by' => $administrator->id,
            'reason' => 'manual', 'previous_result' => ['score' => 45, 'status' => 'scored'],
            'new_result' => ['score' => 60, 'status' => 'scored', 'eligible_case_count' => 5],
            'changed' => true, 'calculation_version' => '1.0',
        ]);
        $this->event($administrator, ['report_id' => $report->id, 'subject_id' => $report->uuid, 'subject_reference' => $report->reference]);

        $response = $this->actingAs($administrator)->get(route('admin.audit.index'))->assertOk();
        $events = $response->viewData('events');
        $this->assertSame(4, $events->total());
        $this->assertSame(['admin', 'evidence', 'status', 'trust'], $events->pluck('source')->sort()->values()->all());
        foreach ($events as $event) {
            $this->assertSame($administrator->id, $event->actor_id);
            $this->assertSame($administrator->name, $event->actor_name);
            $this->assertInstanceOf(Carbon::class, $event->occurred_at);
            $this->assertNotEmpty($event->action);
            $this->assertNotEmpty($event->subject_type);
            $this->assertNotEmpty($event->subject_identifier);
        }
        $status = $events->firstWhere('source', 'status');
        $this->assertSame(['status' => 'under_review'], $status->previous_state);
        $this->assertSame(['status' => 'verified'], $status->new_state);
        $this->assertSame('Fictional administrative assessment explanation.', $status->reason);
        $response->assertSee(route('admin.reports.show', $report), false)
            ->assertSee(route('trust.admin.show', $institution), false);
        $this->assertDatabaseCount('report_status_histories', 1);
        $this->assertDatabaseCount('evidence_access_logs', 1);
        $this->assertDatabaseCount('trust_score_audit_logs', 1);
        $this->assertDatabaseCount('admin_audit_events', 1);
    }

    public function test_drafts_citizen_histories_and_citizen_evidence_access_are_excluded(): void
    {
        $administrator = User::factory()->admin()->create();
        $draft = Report::factory()->draft()->create(['title' => 'PRIVATE-DRAFT-AUDIT']);
        $this->history($draft, $administrator);
        $this->event($administrator, ['report_id' => $draft->id, 'subject_reference' => 'PRIVATE-DRAFT-REFERENCE']);
        $draftEvidence = EvidenceItem::factory()->forReport($draft)->create();
        EvidenceAccessLog::create([
            'evidence_item_id' => $draftEvidence->id, 'user_id' => $administrator->id,
            'action' => EvidenceAccessAction::Downloaded, 'channel' => 'web',
        ]);
        $submitted = Report::factory()->submitted()->create();
        $this->history($submitted, $submitted->user, ['from_status' => 'draft', 'to_status' => 'submitted']);
        $citizenEvidence = EvidenceItem::factory()->forReport($submitted)->create();
        EvidenceAccessLog::create([
            'evidence_item_id' => $citizenEvidence->id, 'user_id' => $submitted->user_id,
            'action' => EvidenceAccessAction::Previewed, 'channel' => 'web',
        ]);

        $response = $this->actingAs($administrator)->get(route('admin.audit.index'))
            ->assertOk()->assertDontSee('PRIVATE-DRAFT')->assertDontSee($citizenEvidence->uuid);
        $this->assertSame(0, $response->viewData('events')->total());
    }

    public function test_action_administrator_dates_and_search_can_be_combined(): void
    {
        $administrator = User::factory()->admin()->create();
        $other = User::factory()->admin()->create();
        $target = $this->event($administrator, ['subject_reference' => 'TU-FILTER-TARGET', 'created_at' => '2026-12-01 23:59:59']);
        $this->event($other, ['subject_reference' => 'TU-FILTER-OTHER-ACTOR', 'created_at' => '2026-12-01 12:00:00']);
        $this->event($administrator, ['subject_reference' => 'TU-FILTER-OTHER-ACTION', 'action' => 'publication.rejected', 'created_at' => '2026-12-01 12:00:00']);
        $this->event($administrator, ['subject_reference' => 'TU-FILTER-OLD', 'created_at' => '2026-11-30 23:59:59']);
        $this->event($administrator, ['subject_reference' => 'TU-FILTER-NEXT-DAY', 'created_at' => '2026-12-02 00:00:00']);

        $response = $this->actingAs($administrator)->get(route('admin.audit.index', [
            'search' => 'TU-FILTER', 'action' => 'publication.approved',
            'administrator' => $administrator->id, 'from' => '2026-12-01', 'to' => '2026-12-01',
        ]))->assertOk()->assertSee($target->subject_reference)->assertDontSee('TU-FILTER-OTHER')->assertDontSee('TU-FILTER-OLD')->assertDontSee('TU-FILTER-NEXT-DAY');
        $this->assertSame(1, $response->viewData('events')->total());

        $byActor = $this->get(route('admin.audit.index', ['search' => $other->name]))->assertOk();
        $this->assertSame(1, $byActor->viewData('events')->total());
    }

    public function test_chronological_order_and_pagination_preserve_filters(): void
    {
        $administrator = User::factory()->admin()->create();
        for ($index = 0; $index < 27; $index++) {
            $this->event($administrator, ['subject_reference' => 'TU-PAGE-'.$index, 'created_at' => now()->subMinutes($index)]);
        }

        $response = $this->actingAs($administrator)->get(route('admin.audit.index', [
            'search' => 'TU-PAGE', 'action' => 'publication.approved', 'administrator' => $administrator->id,
        ]))->assertOk();
        $events = $response->viewData('events');
        $this->assertSame(27, $events->total());
        $this->assertCount(25, $events);
        $this->assertSame('TU-PAGE-0', $events->first()->subject_identifier);
        $this->assertSame('TU-PAGE-24', $events->last()->subject_identifier);
        foreach (['search=TU-PAGE', 'action=publication.approved', 'administrator='.$administrator->id] as $parameter) {
            $this->assertStringContainsString($parameter, $events->url(2));
        }
        $pageTwo = $this->get($events->url(2))->assertOk();
        $this->assertCount(2, $pageTwo->viewData('events'));
    }

    public function test_validation_rejects_unexpected_filters_and_localizes_errors(): void
    {
        $administrator = User::factory()->admin()->create();
        $this->actingAs($administrator)->withSession(['locale' => 'bn'])->from(route('admin.audit.index'))
            ->get(route('admin.audit.index', [
                'search' => ['unexpected'], 'action' => 'delete_all', 'administrator' => 'someone',
                'from' => 'yesterday', 'to' => 'tomorrow', 'page' => -1,
            ]))->assertRedirect(route('admin.audit.index'))->assertSessionHasErrors([
                'search' => __('admin.audit.validation.search'),
                'action' => __('admin.audit.validation.action'),
                'administrator' => __('admin.audit.validation.administrator'),
                'from' => __('admin.audit.validation.date'), 'to' => __('admin.audit.validation.date'),
                'page' => __('admin.audit.validation.page'),
            ]);
        $this->get(route('admin.audit.index', ['from' => '2026-12-05', 'to' => '2026-12-01']))
            ->assertSessionHasErrors(['to' => __('admin.audit.validation.date_order')]);
    }

    public function test_essential_metadata_and_only_whitelisted_states_are_exposed(): void
    {
        $administrator = User::factory()->admin()->create();
        $report = Report::factory()->submitted()->create(['description' => 'CONFIDENTIAL-REPORT-DESCRIPTION']);
        $evidence = EvidenceItem::factory()->forReport($report)->create(['original_name' => 'PRIVATE-ORIGINAL-NAME.jpg']);
        $event = $this->event($administrator, [
            'report_id' => $report->id, 'subject_reference' => $report->reference,
            'reason' => '<script>Fictional escaped explanation</script>',
            'previous_state' => ['approval_status' => 'pending', 'reporter_phone' => 'SECRET-PHONE'],
            'new_state' => ['approval_status' => 'approved', 'privacy_cleared' => true, 'evidence_key' => $evidence->wrapped_key, 'report_description' => $report->description],
        ]);
        EvidenceAccessLog::create([
            'evidence_item_id' => $evidence->id, 'user_id' => $administrator->id,
            'action' => EvidenceAccessAction::Downloaded, 'channel' => 'web',
        ]);

        $response = $this->actingAs($administrator)->get(route('admin.audit.index'))->assertOk()
            ->assertSee($event->reason)->assertDontSee($event->reason, false)
            ->assertDontSee('CONFIDENTIAL-REPORT-DESCRIPTION')->assertDontSee('SECRET-PHONE')
            ->assertDontSee('PRIVATE-ORIGINAL-NAME')->assertDontSee($report->user->email)
            ->assertDontSee($evidence->wrapped_key, false)->assertDontSee($evidence->storage_key, false);

        $row = $response->viewData('events')->firstWhere('source', 'admin');
        $this->assertSame(['approval_status' => 'pending'], $row->previous_state);
        $this->assertSame(['approval_status' => 'approved', 'privacy_cleared' => true], $row->new_state);
    }

    public function test_demoted_and_missing_actors_and_deleted_subjects_retain_safe_history(): void
    {
        $viewer = User::factory()->admin()->create();
        $formerAdmin = User::factory()->admin()->create();
        $report = Report::factory()->submitted()->create(['status' => 'verified']);
        $this->history($report, $formerAdmin);
        $formerAdmin->forceFill(['is_admin' => false])->save();
        $this->event($formerAdmin, ['report_id' => $report->id, 'subject_reference' => $report->reference]);
        $report->delete();
        $deletedActor = User::factory()->admin()->create();
        $snapshot = $this->event($deletedActor, ['subject_reference' => 'TU-RETAINED-SNAPSHOT']);
        $deletedActor->delete();

        $response = $this->actingAs($viewer)->get(route('admin.audit.index'))->assertOk()
            ->assertSee($formerAdmin->name)->assertSee('TU-RETAINED-SNAPSHOT')
            ->assertDontSee(route('admin.reports.show', $report), false);
        $rows = $response->viewData('events');
        $this->assertSame(3, $rows->total());
        $this->assertNull($rows->firstWhere('subject_identifier', 'TU-RETAINED-SNAPSHOT')->actor_id);
        $this->assertNull($rows->firstWhere('source', 'status')->report_uuid);
        $this->assertTrue($response->viewData('administrators')->contains('id', $formerAdmin->id));
        $this->assertNotNull($snapshot->fresh());
    }

    public function test_each_report_review_action_has_a_distinct_audit_action(): void
    {
        $administrator = User::factory()->admin()->create();
        $report = Report::factory()->submitted()->create();
        $transitions = [
            ['submitted', 'under_review', 'report.review_started'],
            ['needs_info', 'under_review', 'report.review_resumed'],
            ['under_review', 'needs_info', 'report.needs_info'],
            ['under_review', 'verified', 'report.verified'],
            ['under_review', 'rejected', 'report.rejected'],
            ['verified', 'action_taken', 'report.action_taken'],
            ['action_taken', 'closed', 'report.closed'],
        ];
        foreach ($transitions as [$from, $to]) {
            $this->history($report, $administrator, ['from_status' => $from, 'to_status' => $to]);
        }

        $actions = app(AdminAuditLogQuery::class)->query()->pluck('action')->all();
        $this->assertSame(array_column($transitions, 2), $actions);
    }

    public function test_audit_interface_is_bilingual_and_has_no_mutation_endpoints(): void
    {
        $administrator = User::factory()->admin()->create();
        $event = $this->event($administrator);
        $this->actingAs($administrator);
        foreach (['en', 'bn'] as $locale) {
            $this->withSession(['locale' => $locale])->get(route('admin.audit.index'))->assertOk()
                ->assertSee(__('admin.audit.title', [], $locale))
                ->assertSee(__('admin.audit.actions.publication.approved', [], $locale));
        }
        $this->post(route('admin.audit.index'))->assertMethodNotAllowed();
        $this->patch('/admin/audit/'.$event->id, ['reason' => 'Changed explanation'])->assertNotFound();
        $this->delete('/admin/audit/'.$event->id)->assertNotFound();
        $this->assertSame('Fictional publication review explanation.', $event->fresh()->reason);
        $this->assertDatabaseCount('admin_audit_events', 1);
    }
}
