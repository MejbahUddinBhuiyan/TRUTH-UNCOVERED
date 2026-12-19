<?php

namespace Tests\Feature\Admin;

use App\Enums\ReportStatus;
use App\Models\PublicCaseSummary;
use App\Models\Report;
use App\Models\ReportStatusHistory;
use App\Models\User;
use App\Services\AdminReportLifecycleService;
use App\Services\AdminReportVerificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ReportLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function report(ReportStatus $status = ReportStatus::Verified): Report
    {
        return Report::factory()->submitted()->create(['status' => $status]);
    }

    private function payload(Report $report, string $status = 'action_taken'): array
    {
        return [
            'lifecycle_status' => $status,
            'lifecycle_note' => 'Fictional maintenance action has been recorded.',
            'lifecycle_revision' => app(AdminReportLifecycleService::class)->revision($report),
        ];
    }

    public function test_guest_and_citizen_cannot_record_progress(): void
    {
        $report = $this->report();
        $url = route('admin.reports.lifecycle', $report);
        $this->post($url, $this->payload($report))->assertRedirect(route('login'));
        $this->actingAs($report->user)->post($url, $this->payload($report))->assertForbidden();
        $this->assertSame(ReportStatus::Verified, $report->fresh()->status);
        $this->assertDatabaseCount('report_status_histories', 0);
    }

    public function test_service_also_rejects_citizens(): void
    {
        $report = $this->report();
        $this->expectException(AuthorizationException::class);
        app(AdminReportLifecycleService::class)->transition(
            $report, $report->user, ReportStatus::ActionTaken,
            'Unauthorized fictional action.', app(AdminReportLifecycleService::class)->revision($report)
        );
    }

    public function test_private_drafts_and_invalid_identifiers_are_protected(): void
    {
        $report = Report::factory()->draft()->create();
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.reports.lifecycle', $report), $this->payload($report))->assertNotFound();
        $this->post('/admin/reports/123/lifecycle', $this->payload($report))->assertNotFound();
        $this->assertSame(ReportStatus::Draft, $report->fresh()->status);
        $this->assertDatabaseCount('report_status_histories', 0);
    }

    public function test_full_lifecycle_records_actor_time_explanation_and_citizen_visible_history(): void
    {
        $report = $this->report();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('admin.reports.lifecycle', $report), $this->payload($report))
            ->assertRedirect(route('admin.reports.show', $report))
            ->assertSessionHas('success', __('admin.lifecycle.saved'));
        $report->refresh();
        $this->assertSame(ReportStatus::ActionTaken, $report->status);
        $actionHistory = $report->statusHistories()->firstOrFail();
        $this->assertSame($admin->id, $actionHistory->changed_by);
        $this->assertSame(ReportStatus::Verified, $actionHistory->from_status);
        $this->assertSame(ReportStatus::ActionTaken, $actionHistory->to_status);
        $this->assertSame('Fictional maintenance action has been recorded.', $actionHistory->note);
        $this->assertNotNull($actionHistory->created_at);

        $this->actingAs($report->user)->get(route('reports.show', $report))->assertOk()
            ->assertSee(ReportStatus::ActionTaken->label())->assertSee($actionHistory->note);
        $this->actingAs($admin)->post(route('admin.reports.lifecycle', $report), [
            ...$this->payload($report, 'closed'),
            'lifecycle_note' => 'Fictional follow-up completed and the case closed.',
        ])->assertRedirect();
        $this->assertSame(ReportStatus::Closed, $report->fresh()->status);
        $this->assertDatabaseCount('report_status_histories', 2);
        $this->actingAs($report->user)->get(route('reports.show', $report))->assertOk()
            ->assertSee(ReportStatus::Closed->label())
            ->assertSee('Fictional follow-up completed and the case closed.');
        $this->assertSame(0, PublicCaseSummary::query()->count());
    }

    public static function invalidTransitions(): array
    {
        return [
            'submitted' => ['submitted', 'action_taken'],
            'under review' => ['under_review', 'action_taken'],
            'needs information' => ['needs_info', 'action_taken'],
            'rejected' => ['rejected', 'action_taken'],
            'closed terminal' => ['closed', 'action_taken'],
            'skips action taken' => ['verified', 'closed'],
            'duplicate action' => ['action_taken', 'action_taken'],
            'verification status' => ['verified', 'under_review'],
            'reverse progress' => ['action_taken', 'verified'],
        ];
    }

    #[DataProvider('invalidTransitions')]
    public function test_invalid_transitions_do_not_modify_status_or_history(string $from, string $to): void
    {
        $report = $this->report(ReportStatus::from($from));
        $this->actingAs(User::factory()->admin()->create())->post(
            route('admin.reports.lifecycle', $report), $this->payload($report, $to)
        )->assertSessionHasErrors('lifecycle_status', null, 'lifecycle');
        $this->assertSame($from, $report->fresh()->status->value);
        $this->assertDatabaseCount('report_status_histories', 0);
    }

    public static function invalidInputs(): array
    {
        return [
            'missing reason' => ['lifecycle_note', null],
            'short reason' => ['lifecycle_note', 'short'],
            'oversized reason' => ['lifecycle_note', str_repeat('x', 2001)],
            'array reason' => ['lifecycle_note', ['unexpected']],
            'missing action' => ['lifecycle_status', null],
            'array action' => ['lifecycle_status', ['unexpected']],
            'missing revision' => ['lifecycle_revision', null],
            'invalid revision' => ['lifecycle_revision', 'unexpected'],
        ];
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_inputs_render_their_own_error_bag_without_a_status_change(string $field, mixed $value): void
    {
        $report = $this->report();
        $this->actingAs(User::factory()->admin()->create())
            ->from(route('admin.reports.show', $report))
            ->post(route('admin.reports.lifecycle', $report), [...$this->payload($report), $field => $value])
            ->assertSessionHasErrors($field, null, 'lifecycle');
        $this->get(route('admin.reports.show', $report))->assertOk();
        $this->assertSame(ReportStatus::Verified, $report->fresh()->status);
        $this->assertDatabaseCount('report_status_histories', 0);
    }

    public function test_stale_revision_and_repeated_decisions_are_rejected(): void
    {
        $report = $this->report();
        $admin = User::factory()->admin()->create();
        $payload = $this->payload($report);
        $this->actingAs($admin)->post(route('admin.reports.lifecycle', $report), $payload)->assertRedirect();
        $report->refresh();
        $this->post(route('admin.reports.lifecycle', $report), [
            ...$payload, 'lifecycle_status' => 'closed',
        ])->assertSessionHasErrors('lifecycle_status', null, 'lifecycle');
        $this->assertSame(ReportStatus::ActionTaken, $report->fresh()->status);
        $this->assertDatabaseCount('report_status_histories', 1);

        $closedPayload = $this->payload($report, 'closed');
        $this->post(route('admin.reports.lifecycle', $report), $closedPayload)->assertRedirect();
        $this->post(route('admin.reports.lifecycle', $report), $closedPayload)
            ->assertSessionHasErrors('lifecycle_status', null, 'lifecycle');
        $this->assertDatabaseCount('report_status_histories', 2);
    }

    public function test_service_requires_an_explicit_revision(): void
    {
        $report = $this->report();
        try {
            app(AdminReportLifecycleService::class)->transition(
                $report, User::factory()->admin()->create(), ReportStatus::ActionTaken,
                'Fictional action without a reviewed snapshot.'
            );
            $this->fail('Expected revision validation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }
        $this->assertDatabaseCount('report_status_histories', 0);
    }

    public function test_lifecycle_status_and_history_are_atomic(): void
    {
        $report = $this->report();
        $admin = User::factory()->admin()->create();
        ReportStatusHistory::creating(function (): void {
            throw new RuntimeException('Simulated lifecycle history failure.');
        });

        try {
            app(AdminReportLifecycleService::class)->transition(
                $report, $admin, ReportStatus::ActionTaken,
                'Fictional action whose history cannot be saved.',
                app(AdminReportLifecycleService::class)->revision($report)
            );
            $this->fail('Expected history failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated lifecycle history failure.', $exception->getMessage());
        } finally {
            ReportStatusHistory::flushEventListeners();
        }
        $this->assertSame(ReportStatus::Verified, $report->fresh()->status);
        $this->assertDatabaseCount('report_status_histories', 0);
    }

    public function test_lifecycle_neither_changes_nor_republishes_an_existing_public_summary(): void
    {
        $report = $this->report();
        $summary = PublicCaseSummary::query()->create([
            'reference' => $report->reference, 'title' => 'Safe fictional public title',
            'summary' => 'A sanitized fictional summary.', 'category' => $report->category->value,
            'division' => 'Dhaka', 'approval_status' => 'approved',
            'visibility' => 'published', 'published_at' => now()->subDay(),
        ]);
        $original = $summary->fresh()->getRawOriginal();
        $this->actingAs(User::factory()->admin()->create())->post(
            route('admin.reports.lifecycle', $report), [
                ...$this->payload($report), 'visibility' => 'hidden',
                'approval_status' => 'rejected', 'publication_requested' => false,
            ]
        )->assertRedirect();
        $this->assertSame($original, $summary->fresh()->getRawOriginal());
        $this->assertSame(1, PublicCaseSummary::query()->count());
        $this->get(route('public-reports.show', $report->reference))->assertOk()
            ->assertSee('Safe fictional public title')->assertDontSee($report->description);
    }

    public function test_forms_actions_and_messages_are_localized_and_separate_from_verification(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        foreach (['en', 'bn'] as $locale) {
            $report = $this->report();
            $this->withSession(['locale' => $locale])->get(route('admin.reports.show', $report))
                ->assertOk()->assertSee(__('cases.ui.admin_title', [], $locale))
                ->assertSee(__('cases.stages.action_taken', [], $locale))
                ->assertSee(__('admin.review.no_actions', [], $locale))
                ->assertSee('name="revision"', false)
                ->assertDontSee('name="lifecycle_revision"', false)
                ->assertDontSee('action="'.route('admin.reports.status', $report).'"', false);
            $this->post(route('admin.reports.lifecycle', $report), [
                ...$this->payload($report), 'lifecycle_note' => 'short',
            ])->assertSessionHasErrors([
                'lifecycle_note' => __('admin.lifecycle.validation.note', [], $locale),
            ], null, 'lifecycle');
            $this->post(route('admin.reports.lifecycle', $report), $this->payload($report))
                ->assertSessionHas('success', __('admin.lifecycle.saved', [], $locale));
            $report->refresh();
            $this->get(route('admin.reports.show', $report))->assertOk()
                ->assertSee(__('cases.stages.closed', [], $locale));
        }
    }

    public function test_closed_case_has_no_progress_form(): void
    {
        $report = $this->report(ReportStatus::Closed);
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.reports.show', $report))
            ->assertOk()->assertSee(__('cases.ui.no_next_stage'))
            ->assertDontSee('data-case-stage-form', false)
            ->assertDontSee('name="lifecycle_note"', false);
    }

    public function test_lifecycle_reasons_are_escaped_in_history(): void
    {
        $report = $this->report();
        $note = '<script>alert("fictional action")</script>';
        $this->actingAs(User::factory()->admin()->create())->followingRedirects()
            ->post(route('admin.reports.lifecycle', $report), [
                ...$this->payload($report), 'lifecycle_note' => $note,
            ])->assertOk()->assertSee($note)->assertDontSee($note, false);
    }

    public function test_verification_service_still_rejects_lifecycle_actions(): void
    {
        $report = $this->report();
        $this->expectException(ValidationException::class);
        app(AdminReportVerificationService::class)->transition(
            $report, User::factory()->admin()->create(), ReportStatus::ActionTaken,
            'The initial verification workflow cannot manage case progress.'
        );
    }

    public function test_lifecycle_history_appears_in_admin_audit_logs(): void
    {
        $report = $this->report();
        $this->actingAs(User::factory()->admin()->create())->post(
            route('admin.reports.lifecycle', $report), $this->payload($report)
        )->assertRedirect();
        $this->get(route('admin.audit.index', ['action' => 'report.action_taken']))
            ->assertOk()->assertSee($report->reference)
            ->assertSee('Fictional maintenance action has been recorded.');
    }

    public function test_lifecycle_post_retains_csrf_protection(): void
    {
        $this->app->instance(ValidateCsrfToken::class, new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $report = $this->report();
        $this->actingAs(User::factory()->admin()->create())->withSession(['_token' => 'fictional-lifecycle-token']);
        $this->post(route('admin.reports.lifecycle', $report), $this->payload($report))->assertStatus(419);
        $this->assertDatabaseCount('report_status_histories', 0);
        $this->post(route('admin.reports.lifecycle', $report), [
            ...$this->payload($report), '_token' => 'fictional-lifecycle-token',
        ])->assertRedirect();
    }
}
