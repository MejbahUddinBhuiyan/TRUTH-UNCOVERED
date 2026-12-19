<?php

namespace Tests\Feature\Admin;

use App\Enums\ReportStatus;
use App\Models\AdminAuditEvent;
use App\Models\EvidenceItem;
use App\Models\PublicationReview;
use App\Models\PublicCaseSummary;
use App\Models\Report;
use App\Models\User;
use App\Services\AdminPublicationService;
use App\Services\PublicReportPublicationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class PublicationReviewTest extends TestCase
{
    use RefreshDatabase;

    private function verified(array $attributes = []): Report
    {
        return Report::factory()->submitted()->create(['status' => ReportStatus::Verified, ...$attributes]);
    }

    private function safeFields(): array
    {
        return [
            'title' => 'Fictional public safety summary',
            'summary' => 'A fictional, sanitized account prepared for public disclosure.',
            'category' => 'Hazard', 'division' => 'Dhaka', 'district' => 'Dhaka',
            'institution_name' => 'Fictional Example Office', 'incident_date' => '2026-11-15',
        ];
    }

    private function act(Report $report, User $admin, string $action, array $data = []): PublicationReview
    {
        return app(AdminPublicationService::class)->handle($report, $admin, $action, [
            'reason' => 'A fictional administrative publication decision.',
            'confirmation' => '1', ...$data,
        ], PublicationReview::query()->where('report_id', $report->id)->value('version') ?? 0);
    }

    private function ready(Report $report, User $admin): PublicationReview
    {
        $this->act($report, $admin, 'save_draft', $this->safeFields());
        $this->act($report, $admin, 'authorize', [
            'authorization_basis' => 'Fictional recorded permission reference REQUEST-001 for this sanitized summary.',
        ]);
        $this->act($report, $admin, 'clear_privacy');

        return $this->act($report, $admin, 'approve');
    }

    public function test_guest_and_citizen_cannot_manage_publication(): void
    {
        $report = $this->verified();
        $urls = [route('admin.publication.index'), route('admin.publication.show', $report)];
        foreach ($urls as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
        $this->post(route('admin.publication.update', $report))->assertRedirect(route('login'));
        $this->actingAs($report->user);
        foreach ($urls as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post(route('admin.publication.update', $report), [
            'action' => 'reject', 'version' => 0, 'reason' => 'An unauthorized publication decision.',
        ])->assertForbidden();
        $this->assertDatabaseCount('publication_reviews', 0);
        $this->assertDatabaseCount('admin_audit_events', 0);
    }

    public function test_service_independently_enforces_administrator_authorization(): void
    {
        $report = $this->verified();
        $this->expectException(AuthorizationException::class);
        $this->act($report, $report->user, 'save_draft', $this->safeFields());
    }

    public function test_routes_are_protected_and_uuid_bound(): void
    {
        foreach (['index', 'show', 'update'] as $action) {
            $route = Route::getRoutes()->getByName('admin.publication.'.$action);
            $this->assertContains('auth', $route->gatherMiddleware());
            $this->assertContains('admin', $route->gatherMiddleware());
            if ($action === 'update') {
                $this->assertContains('throttle:20,1', $route->gatherMiddleware());
            }
        }
        $this->actingAs(User::factory()->admin()->create())->get('/admin/publication/1')->assertNotFound();
    }

    public function test_drafts_remain_inaccessible_and_public_fields_start_blank(): void
    {
        $admin = User::factory()->admin()->create();
        $draft = Report::factory()->draft()->create(['title' => 'Private unfinished draft']);
        $verified = $this->verified(['description' => 'PRIVATE-DESCRIPTION-NEVER-PREFILL']);
        $this->actingAs($admin)->get(route('admin.publication.index'))->assertOk()
            ->assertDontSee($draft->title)->assertSee($verified->title);
        $this->get(route('admin.publication.show', $draft))->assertNotFound();
        $this->post(route('admin.publication.update', $draft), [
            'action' => 'save_draft', 'version' => 0, 'reason' => 'An attempt to review a private draft.', ...$this->safeFields(),
        ])->assertNotFound();
        $response = $this->get(route('admin.publication.show', $verified))->assertOk()
            ->assertDontSee($verified->description);
        $review = $response->viewData('review');
        foreach (['title', 'summary', 'division', 'category', 'institution_name'] as $field) {
            $this->assertNull($review->$field);
        }
        $this->assertFalse($review->publication_requested);
        $this->assertFalse($review->privacy_cleared);
        $this->assertSame(0, $review->version);
    }

    public static function unverifiedStatuses(): array
    {
        return array_map(fn ($status) => [$status], ['submitted', 'under_review', 'needs_info', 'rejected']);
    }

    #[DataProvider('unverifiedStatuses')]
    public function test_unverified_reports_cannot_prepare_or_publish(string $status): void
    {
        $report = $this->verified(['status' => $status]);
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.publication.update', $report), [
                'action' => 'save_draft', 'version' => 0,
                'reason' => 'Attempt to publish before internal verification.', ...$this->safeFields(),
                'approval_status' => 'approved', 'privacy_cleared' => true, 'publication_requested' => true,
            ])->assertSessionHasErrors('action');
        $this->assertDatabaseCount('publication_reviews', 0);
        $this->assertDatabaseCount('public_case_summaries', 0);
        $this->assertDatabaseCount('admin_audit_events', 0);
    }

    public function test_existing_verified_lifecycle_states_are_eligible_without_automatic_publication(): void
    {
        $admin = User::factory()->admin()->create();
        foreach ([ReportStatus::Verified, ReportStatus::ActionTaken, ReportStatus::Closed] as $status) {
            $report = $this->verified(['status' => $status]);
            $review = $this->act($report, $admin, 'save_draft', $this->safeFields());
            $this->assertSame('pending', $review->approval_status);
            $this->assertFalse($review->publication_requested);
            $this->assertFalse($review->privacy_cleared);
        }
        $this->assertDatabaseCount('public_case_summaries', 0);
    }

    public function test_explicit_workflow_records_gates_and_only_publish_makes_summary_public(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->verified();
        $review = $this->ready($report, $admin);
        $this->assertTrue($review->publication_requested);
        $this->assertSame($admin->id, $review->authorized_by);
        $this->assertNotNull($review->authorized_at);
        $this->assertTrue($review->privacy_cleared);
        $this->assertSame($admin->id, $review->privacy_cleared_by);
        $this->assertNotNull($review->privacy_cleared_at);
        $this->assertSame('approved', $review->approval_status);
        $this->assertSame($admin->id, $review->reviewed_by);
        $this->assertNotNull($review->reviewed_at);
        $this->assertDatabaseCount('public_case_summaries', 0);

        $this->actingAs($admin)->post(route('admin.publication.update', $report), [
            'action' => 'publish', 'version' => $review->version,
            'reason' => 'All separate publication requirements are confirmed.', 'confirmation' => '1',
        ])->assertRedirect(route('admin.publication.show', $report))
            ->assertSessionHas('success', __('admin.publication.saved'));
        $this->get(route('public-reports.show', $report->reference))->assertOk()->assertSee($this->safeFields()['summary']);
        $this->assertDatabaseHas('admin_audit_events', ['action' => 'publication.published', 'actor_id' => $admin->id, 'report_id' => $report->id]);
    }

    public static function failedGates(): array
    {
        return [
            'request' => [['publication_requested' => false], 'authorization_required'],
            'authorization provenance' => [['authorization_basis' => null], 'authorization_required'],
            'privacy' => [['privacy_cleared' => false], 'privacy_required'],
            'privacy provenance' => [['privacy_cleared_at' => null], 'privacy_required'],
            'approval' => [['approval_status' => 'pending'], 'approval_required'],
            'imported approval without review timestamp' => [['reviewed_at' => null], 'approval_required'],
            'rejection' => [['approval_status' => 'rejected'], 'approval_required'],
            'summary' => [['summary' => null], 'summary_required'],
        ];
    }

    #[DataProvider('failedGates')]
    public function test_each_publication_gate_is_enforced_against_persisted_state(array $changes, string $error): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->verified();
        $review = $this->ready($report, $admin);
        $review->forceFill($changes)->save();
        $before = AdminAuditEvent::count();
        $this->actingAs($admin)->post(route('admin.publication.update', $report), [
            'action' => 'publish', 'version' => $review->version, 'confirmation' => '1',
            'reason' => 'Attempt to override a persisted publication gate.',
            'publication_requested' => true, 'privacy_cleared' => true, 'approval_status' => 'approved',
        ])->assertSessionHasErrors(['action' => __('admin.publication.validation.'.$error)]);
        $this->assertDatabaseCount('public_case_summaries', 0);
        $this->assertDatabaseCount('admin_audit_events', $before);
        $this->assertSame($review->version, $review->fresh()->version);
    }

    public function test_clearance_and_approval_require_complete_summary_and_authorization(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->verified();
        $this->actingAs($admin)->post(route('admin.publication.update', $report), [
            'action' => 'clear_privacy', 'version' => 0, 'reason' => 'Attempt to clear an empty summary.',
        ])->assertSessionHasErrors('action');
        $review = $this->act($report, $admin, 'save_draft', $this->safeFields());
        $this->post(route('admin.publication.update', $report), [
            'action' => 'approve', 'version' => $review->version, 'reason' => 'Attempt to approve without authorization.',
        ])->assertSessionHasErrors(['action' => __('admin.publication.validation.authorization_required')]);
        $review = $this->act($report, $admin, 'authorize', ['authorization_basis' => 'Fictional signed request reference REQUEST-002.']);
        $this->post(route('admin.publication.update', $report), [
            'action' => 'approve', 'version' => $review->version, 'reason' => 'Attempt to approve without privacy review.',
        ])->assertSessionHasErrors(['action' => __('admin.publication.validation.privacy_required')]);
        $this->assertDatabaseCount('public_case_summaries', 0);
    }

    public function test_publication_copies_only_explicit_safe_fields_and_audit_has_no_private_payload(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->verified(['description' => 'PRIVATE-DESCRIPTION-SECRET', 'upazila_or_location' => 'PRIVATE-ADDRESS-SECRET']);
        $report->user->forceFill(['name' => 'PRIVATE-REPORTER-SECRET', 'email' => 'private-reporter@example.test'])->save();
        $report->statusHistories()->create([
            'changed_by' => $admin->id, 'from_status' => 'under_review', 'to_status' => 'verified',
            'note' => 'PRIVATE-INTERNAL-NOTE-SECRET', 'created_at' => now(),
        ]);
        $item = EvidenceItem::factory()->forReport($report)->create(['description' => 'PRIVATE-EVIDENCE-SECRET']);
        $this->act($report, $admin, 'save_draft', [
            ...$this->safeFields(), 'reporter_name' => $report->user->name,
            'description' => $report->description, 'evidence_url' => '/private/'.$item->storage_key,
            'privacy_cleared' => true, 'approval_status' => 'approved', 'publication_requested' => true,
        ]);
        $this->act($report, $admin, 'authorize', ['authorization_basis' => 'Fictional permission reference REQUEST-003.']);
        $this->act($report, $admin, 'clear_privacy');
        $this->act($report, $admin, 'approve');
        $this->act($report, $admin, 'publish');
        $summary = PublicCaseSummary::sole();
        $this->assertSame($this->safeFields()['summary'], $summary->summary);
        $this->assertArrayNotHasKey('evidence_url', $summary->getAttributes());
        $this->assertArrayNotHasKey('reporter_name', $summary->getAttributes());
        $public = $this->get(route('public-reports.show', $report->reference))->assertOk();
        foreach (['PRIVATE-DESCRIPTION-SECRET', 'PRIVATE-ADDRESS-SECRET', 'PRIVATE-REPORTER-SECRET', 'private-reporter@example.test', 'PRIVATE-INTERNAL-NOTE-SECRET', 'PRIVATE-EVIDENCE-SECRET', $item->storage_key, $item->wrapped_key] as $secret) {
            $public->assertDontSee($secret);
            $this->assertStringNotContainsString($secret, AdminAuditEvent::all()->toJson());
        }
        $event = AdminAuditEvent::where('action', 'publication.published')->sole();
        $this->assertSame($report->uuid, $event->subject_id);
        $this->assertSame($report->reference, $event->subject_reference);
        $this->assertSame('report', $event->subject_type);
        $this->assertSame('hidden', $event->previous_state['visibility']);
        $this->assertSame('published', $event->new_state['visibility']);
        $this->assertNotNull($event->created_at);
        $this->assertSame($admin->id, $event->actor_id);
    }

    public function test_resynchronization_is_idempotent_and_preserves_original_publication_time(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->verified();
        $this->ready($report, $admin);
        $this->act($report, $admin, 'publish');
        $first = PublicCaseSummary::sole();
        $this->travel(1)->hours();
        $this->act($report, $admin, 'publish');
        $second = PublicCaseSummary::sole();
        $this->assertSame($first->id, $second->id);
        $this->assertEquals($first->published_at, $second->published_at);
        $this->assertDatabaseCount('public_case_summaries', 1);
    }

    public function test_revocation_hides_web_and_api_and_requires_new_clearance_and_approval(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->verified();
        $this->ready($report, $admin);
        $this->act($report, $admin, 'publish');
        $review = $this->act($report, $admin, 'revoke');
        $this->assertNotNull($review->revoked_at);
        $this->assertSame('pending', $review->approval_status);
        $this->assertFalse($review->privacy_cleared);
        $this->assertDatabaseHas('public_case_summaries', ['reference' => $report->reference, 'visibility' => 'hidden', 'published_at' => null]);
        $this->get(route('public-reports.show', $report->reference))->assertNotFound();
        $this->get('/api/v1/public/reports/'.$report->reference)->assertNotFound();
        $this->assertSame('revoked', app(AdminPublicationService::class)->state($report->fresh()));
        $this->assertDatabaseHas('admin_audit_events', ['action' => 'publication.revoked', 'report_id' => $report->id]);
    }

    public static function changesThatHide(): array
    {
        return [
            'edit public draft' => ['save_draft'],
            'replace authorization' => ['authorize'],
            'withdraw authorization' => ['withdraw_authorization'],
            'reject publication' => ['reject'],
        ];
    }

    #[DataProvider('changesThatHide')]
    public function test_changing_approved_content_or_authorization_and_rejection_hides_existing_publication(string $action): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->verified();
        $this->ready($report, $admin);
        $this->act($report, $admin, 'publish');
        $review = $this->act($report, $admin, $action, [
            ...$this->safeFields(), 'summary' => 'A revised fictional sanitized public summary.',
            'authorization_basis' => 'A replacement fictional authorization with different permitted scope.',
        ]);
        $this->assertFalse($review->privacy_cleared);
        $this->assertNotSame('approved', $review->approval_status);
        $this->assertDatabaseHas('public_case_summaries', ['reference' => $report->reference, 'visibility' => 'hidden']);
        $this->get(route('public-reports.show', $report->reference))->assertNotFound();
        $this->assertDatabaseHas('admin_audit_events', ['action' => 'publication.hidden', 'report_id' => $report->id]);
        if ($action === 'withdraw_authorization') {
            $this->assertFalse($review->publication_requested);
            $this->assertNull($review->authorization_basis);
            $this->assertNull($review->authorized_by);
        }
        if ($action === 'authorize') {
            $this->assertNull($review->reviewed_by);
            $this->assertNull($review->privacy_cleared_by);
        }
    }

    public function test_hiding_remains_possible_for_existing_reviews_after_loss_of_eligibility(): void
    {
        $admin = User::factory()->admin()->create();
        foreach (['revoke', 'withdraw_authorization'] as $action) {
            $report = $this->verified();
            $this->ready($report, $admin);
            $this->act($report, $admin, 'publish');
            $report->forceFill(['status' => ReportStatus::Rejected])->save();
            $this->act($report, $admin, $action);
            $this->get(route('public-reports.show', $report->reference))->assertNotFound();
        }
    }

    public function test_stale_and_repeated_submissions_cannot_overwrite_newer_review(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->verified();
        $review = $this->act($report, $admin, 'save_draft', $this->safeFields());
        $payload = ['action' => 'authorize', 'version' => $review->version, 'reason' => 'A fictional authorization decision.', 'authorization_basis' => 'A fictional signed publication request.'];
        $this->actingAs($admin)->post(route('admin.publication.update', $report), $payload)->assertRedirect();
        $before = AdminAuditEvent::count();
        $this->post(route('admin.publication.update', $report), $payload)->assertSessionHasErrors('version');
        $this->assertDatabaseCount('admin_audit_events', $before);
        $this->assertSame($review->version + 1, $review->fresh()->version);
    }

    public function test_publish_checks_the_locked_current_report_instead_of_stale_eligible_instance(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->verified();
        $this->ready($report, $admin);
        Report::whereKey($report->id)->update(['status' => 'under_review']);
        try {
            $this->act($report, $admin, 'publish');
            $this->fail('Expected current eligibility validation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('action', $exception->errors());
        }
        $this->assertDatabaseCount('public_case_summaries', 0);
    }

    public function test_publication_failure_rolls_back_review_revision_and_audit(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->verified();
        $review = $this->ready($report, $admin);
        $before = AdminAuditEvent::count();
        $publication = Mockery::mock(PublicReportPublicationService::class);
        $publication->shouldReceive('sync')->once()->andThrow(new RuntimeException('Simulated publication failure.'));
        try {
            (new AdminPublicationService($publication))->handle($report, $admin, 'publish', [
                'reason' => 'A fictional publication that cannot be saved.', 'confirmation' => '1',
            ], $review->version);
            $this->fail('Expected publication persistence failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated publication failure.', $exception->getMessage());
        }
        $this->assertSame($review->version, $review->fresh()->version);
        $this->assertDatabaseCount('public_case_summaries', 0);
        $this->assertDatabaseCount('admin_audit_events', $before);
    }

    public function test_audit_failure_rolls_back_the_public_record_and_review_revision(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->verified();
        $review = $this->ready($report, $admin);
        $before = AdminAuditEvent::count();
        AdminAuditEvent::creating(function (): void {
            throw new RuntimeException('Simulated audit failure.');
        });
        try {
            $this->act($report, $admin, 'publish');
            $this->fail('Expected audit persistence failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated audit failure.', $exception->getMessage());
        } finally {
            AdminAuditEvent::flushEventListeners();
        }
        $this->assertSame($review->version, $review->fresh()->version);
        $this->assertDatabaseCount('public_case_summaries', 0);
        $this->assertDatabaseCount('admin_audit_events', $before);
    }

    public static function invalidReasons(): array
    {
        return [[''], ['short'], [str_repeat('a', 2001)], [str_repeat(' ', 20)], [['unexpected']]];
    }

    #[DataProvider('invalidReasons')]
    public function test_invalid_decision_reasons_do_not_persist(mixed $reason): void
    {
        $report = $this->verified();
        $this->actingAs(User::factory()->admin()->create())->post(route('admin.publication.update', $report), [
            'action' => 'save_draft', 'version' => 0, 'reason' => $reason, ...$this->safeFields(),
        ])->assertSessionHasErrors('reason');
        $this->assertDatabaseCount('publication_reviews', 0);
        $this->assertDatabaseCount('admin_audit_events', 0);
    }

    public static function invalidPublicFields(): array
    {
        return [
            [['title' => str_repeat('a', 201)], 'title'],
            [['summary' => str_repeat('a', 5001)], 'summary'],
            [['division' => str_repeat('a', 81)], 'division'],
            [['district' => str_repeat('a', 101)], 'district'],
            [['institution_name' => str_repeat('a', 161)], 'institution_name'],
            [['category' => 'unsupported'], 'category'],
            [['incident_date' => 'not-a-date'], 'incident_date'],
        ];
    }

    #[DataProvider('invalidPublicFields')]
    public function test_public_draft_validation_respects_the_actual_directory_schema(array $changes, string $field): void
    {
        $report = $this->verified();
        $this->actingAs(User::factory()->admin()->create())->post(route('admin.publication.update', $report), [
            'action' => 'save_draft', 'version' => 0, 'reason' => 'A fictional invalid public summary.',
            ...$this->safeFields(), ...$changes,
        ])->assertSessionHasErrors($field);
        $this->assertDatabaseCount('publication_reviews', 0);
        $this->assertDatabaseCount('admin_audit_events', 0);
    }

    public function test_malformed_actions_revisions_and_missing_authorization_basis_are_rejected(): void
    {
        $report = $this->verified();
        $this->actingAs(User::factory()->admin()->create());
        foreach ([['action' => 'unsupported', 'version' => 0, 'field' => 'action'], ['action' => 'reject', 'version' => ['unexpected'], 'field' => 'version'], ['action' => 'authorize', 'version' => 0, 'field' => 'authorization_basis']] as $input) {
            $this->post(route('admin.publication.update', $report), [
                ...$input, 'reason' => 'A fictional invalid publication operation.',
            ])->assertSessionHasErrors($input['field']);
        }
        $this->assertDatabaseCount('publication_reviews', 0);
    }

    public function test_publish_and_revoke_require_confirmation_in_requests_and_the_service(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->verified();
        $this->ready($report, $admin);
        $this->actingAs($admin);
        foreach (['publish', 'revoke'] as $action) {
            $version = PublicationReview::sole()->version;
            $this->post(route('admin.publication.update', $report), [
                'action' => $action, 'version' => $version, 'reason' => 'A fictional operation without confirmation.',
            ])->assertSessionHasErrors('confirmation');
            try {
                app(AdminPublicationService::class)->handle($report, $admin, $action, [
                    'reason' => 'A direct operation without confirmation.',
                ], $version);
                $this->fail('Expected confirmation validation.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('confirmation', $exception->errors());
            }
        }
        $this->assertDatabaseCount('public_case_summaries', 0);
    }

    public function test_publication_workspace_and_validation_are_bilingual_and_preview_is_escaped(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->verified();
        $payload = '<script>alert("fictional public summary")</script>';
        $review = $this->act($report, $admin, 'save_draft', [...$this->safeFields(), 'summary' => $payload, 'reason' => $payload]);
        $this->actingAs($admin);
        foreach (['en', 'bn'] as $locale) {
            $this->withSession(['locale' => $locale])->get(route('admin.publication.index'))
                ->assertOk()->assertSee(__('admin.publication.title', [], $locale));
            $this->get(route('admin.publication.show', $report))->assertOk()
                ->assertSee('<html lang="'.$locale.'">', false)
                ->assertSee(__('admin.publication.preview', [], $locale))
                ->assertSee($payload)->assertDontSee($payload, false);
            $this->post(route('admin.publication.update', $report), [
                'action' => 'reject', 'version' => $review->version, 'reason' => 'short',
            ])->assertSessionHasErrors(['reason' => __('admin.publication.validation.reason', [], $locale)]);
        }
    }

    public function test_queue_search_state_filters_and_pagination_are_consistent(): void
    {
        $admin = User::factory()->admin()->create();
        $awaiting = $this->verified(['title' => 'Fictional awaiting publication']);
        $approved = $this->verified();
        $this->ready($approved, $admin);
        $published = $this->verified();
        $this->ready($published, $admin);
        $this->act($published, $admin, 'publish');
        $rejected = $this->verified();
        $this->act($rejected, $admin, 'reject');
        $revoked = $this->verified();
        $this->ready($revoked, $admin);
        $this->act($revoked, $admin, 'publish');
        $this->act($revoked, $admin, 'revoke');
        $this->actingAs($admin);
        foreach (['awaiting' => $awaiting, 'approved' => $approved, 'published' => $published, 'rejected' => $rejected, 'revoked' => $revoked] as $state => $report) {
            $response = $this->get(route('admin.publication.index', ['state' => $state]))->assertOk();
            $this->assertSame([$report->id], $response->viewData('reports')->pluck('id')->all());
            $this->assertSame($state, $response->viewData('reports')->first()->publication_state);
        }
        $this->get(route('admin.publication.index', ['search' => $published->reference]))->assertOk()->assertViewHas('reports', fn ($reports) => $reports->total() === 1);
        Report::factory()->submitted()->count(16)->create(['status' => 'verified', 'title' => 'Fictional pagination summary']);
        $response = $this->get(route('admin.publication.index', ['search' => 'Fictional pagination', 'state' => 'awaiting']))->assertOk();
        $this->assertSame(16, $response->viewData('reports')->total());
        $this->assertCount(15, $response->viewData('reports'));
        $response->assertSee('state=awaiting', false)->assertSee('search=Fictional%20pagination', false);
        $this->get(route('admin.publication.index', ['state' => 'invalid']))->assertSessionHasErrors('state');
    }

    public function test_csrf_is_enforced_with_testing_bypass_disabled(): void
    {
        $this->app->instance(ValidateCsrfToken::class, new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $report = $this->verified();
        $this->actingAs(User::factory()->admin()->create())->withSession(['_token' => 'fictional-csrf-token']);
        $payload = ['action' => 'save_draft', 'version' => 0, 'reason' => 'A fictional CSRF protected summary.', ...$this->safeFields()];
        $this->post(route('admin.publication.update', $report), $payload)->assertStatus(419);
        $this->assertDatabaseCount('publication_reviews', 0);
        $this->post(route('admin.publication.update', $report), [...$payload, '_token' => 'fictional-csrf-token'])->assertRedirect();
        $this->assertDatabaseCount('publication_reviews', 1);
    }

    public function test_new_persistence_is_separate_and_does_not_change_existing_public_or_evidence_tables(): void
    {
        $this->assertTrue(Schema::hasTable('publication_reviews'));
        $this->assertTrue(Schema::hasTable('admin_audit_events'));
        $this->assertFalse(Schema::hasColumn('public_case_summaries', 'reporter_name'));
        $this->assertFalse(Schema::hasColumn('public_case_summaries', 'evidence_url'));
        $this->assertTrue(Schema::hasColumn('evidence_items', 'wrapped_key'));
    }
}
