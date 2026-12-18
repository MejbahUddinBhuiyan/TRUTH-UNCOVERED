<?php

namespace Tests\Feature\Admin;

use App\Enums\ReportStatus;
use App\Models\AdminAuditEvent;
use App\Models\PublicationReview;
use App\Models\Report;
use App\Models\User;
use App\Services\AdminPublicationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MonetaryPublicationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    private function report(): Report
    {
        return Report::factory()->submitted()->create([
            'status' => ReportStatus::Verified, 'category' => 'Bribery', 'bribe_amount' => '6789.12',
        ]);
    }

    private function fields(): array
    {
        return [
            'title' => 'Fictional reviewed public summary', 'summary' => 'A sanitized fictional report prepared for public disclosure.',
            'category' => 'Bribery', 'division' => 'Dhaka', 'district' => 'Dhaka', 'incident_date' => '2026-11-15',
        ];
    }

    private function act(Report $report, string $action, array $data = []): PublicationReview
    {
        return app(AdminPublicationService::class)->handle($report, $this->admin, $action, [
            'reason' => 'An explicit fictional publication decision for this test.',
            'confirmation' => '1',
            'monetary_authorization_basis' => 'PRIVATE-MONETARY-PERMISSION-REFERENCE for aggregate use only.',
            ...$data,
        ], PublicationReview::where('report_id', $report->id)->value('version') ?? 0);
    }

    private function ready(Report $report, bool $publish = true): PublicationReview
    {
        $this->act($report, 'save_draft', $this->fields());
        $this->act($report, 'authorize', ['authorization_basis' => 'Recorded public-summary permission for this fictional report.']);
        $this->act($report, 'clear_privacy');
        $review = $this->act($report, 'approve');

        return $publish ? $this->act($report, 'publish') : $review;
    }

    public function test_verification_and_publication_do_not_automatically_authorize_money(): void
    {
        $report = $this->report();
        $this->assertNull($report->publicationReview);
        $review = $this->ready($report);
        $this->assertNull($review->aggregate_bribe_amount);
        $this->assertNull($review->monetary_authorized_at);
        $this->assertNull($review->monetary_authorized_by);

        $review = $this->act($report, 'authorize_monetary');
        $this->assertSame('6789.12', $review->aggregate_bribe_amount);
        $this->assertSame($this->admin->id, $review->monetary_authorized_by);
        $this->assertNotNull($review->monetary_authorized_at);
        $this->assertTrue($review->publication_requested);
        $this->assertSame('approved', $review->approval_status);
    }

    public function test_monetary_permission_requires_published_approval_and_explicit_basis_and_confirmation(): void
    {
        $report = $this->report();
        $review = $this->ready($report, false);
        $this->actingAs($this->admin)->postJson(route('admin.publication.update', $report), [
            'action' => 'authorize_monetary', 'version' => $review->version, 'reason' => 'An explicit monetary permission request.',
        ])->assertUnprocessable()->assertJsonValidationErrors(['confirmation', 'monetary_authorization_basis']);

        try {
            $this->act($report, 'authorize_monetary');
            $this->fail('Approval without publication must not authorize monetary analytics.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('action', $exception->errors());
        }
        $this->assertNull($review->refresh()->aggregate_bribe_amount);
        $this->act($report, 'publish');
        foreach ([['publication_requested' => false], ['privacy_cleared' => false], ['approval_status' => 'pending']] as $gate) {
            $review->refresh()->forceFill($gate)->save();
            try {
                $this->act($report, 'authorize_monetary');
                $this->fail('A missing publication gate must reject monetary permission.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('action', $exception->errors());
            }
            $review->forceFill(['publication_requested' => true, 'privacy_cleared' => true, 'approval_status' => 'approved'])->save();
        }
        foreach (['authorized', 'privacy_cleared', 'reviewed'] as $provenance) {
            foreach ([$provenance.'_by' => null, $provenance.'_at' => now()->addDay()] as $field => $invalid) {
                $original = $review->refresh()->getAttribute($field);
                $review->forceFill([$field => $invalid])->save();
                try {
                    $this->act($report, 'authorize_monetary');
                    $this->fail('Incomplete or future-dated provenance must reject monetary permission.');
                } catch (ValidationException $exception) {
                    $this->assertSame([__('admin.publication.validation.monetary_publication_required')], $exception->errors()['action']);
                }
                $this->assertNull($review->refresh()->monetary_authorized_at);
                $review->forceFill([$field => $original])->save();
            }
        }
    }

    public function test_raw_invalid_or_missing_values_and_mismatched_categories_cannot_be_authorized(): void
    {
        $report = $this->report();
        $review = $this->ready($report);
        foreach ([null, '-1', '10.999', 'not-money', '10000000000.00'] as $amount) {
            DB::table('reports')->where('id', $report->id)->update(['bribe_amount' => $amount]);
            try {
                $this->act($report, 'authorize_monetary');
                $this->fail('Invalid stored money must not be rounded into an authorized amount.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('bribe_amount', $exception->errors());
            }
            $this->assertNull($review->refresh()->aggregate_bribe_amount);
        }
        $report->publicSummary()->update(['category' => 'Hazard']);
        try {
            $this->act($report, 'authorize_monetary');
            $this->fail('Published and private incident categories must agree.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('action', $exception->errors());
        }
    }

    public function test_material_publication_changes_clear_money_but_no_op_saves_preserve_it(): void
    {
        foreach (['save_draft', 'authorize', 'withdraw_authorization', 'reject', 'revoke'] as $action) {
            $report = $this->report();
            $this->ready($report);
            $authorized = $this->act($report, 'authorize_monetary');
            $noop = $this->act($report, 'save_draft', $this->fields());
            $this->assertSame($authorized->version, $noop->version);
            $this->assertSame('6789.12', $noop->aggregate_bribe_amount);
            $data = match ($action) {
                'save_draft' => [...$this->fields(), 'title' => 'A materially changed safe summary'],
                'authorize' => ['authorization_basis' => 'Different public permission source requiring a new review.'],
                default => [],
            };
            $review = $this->act($report, $action, $data);
            foreach (['aggregate_bribe_amount', 'monetary_authorization_basis', 'monetary_authorized_by', 'monetary_authorized_at'] as $field) {
                $this->assertNull($review->$field);
            }
        }
    }

    public function test_explicit_revocation_works_after_status_becomes_ineligible(): void
    {
        $report = $this->report();
        $this->ready($report);
        $this->act($report, 'authorize_monetary');
        $report->forceFill(['status' => ReportStatus::Rejected])->save();
        $review = $this->act($report, 'revoke_monetary');
        $this->assertNull($review->aggregate_bribe_amount);
        $this->assertNull($review->monetary_authorized_at);
        $this->assertDatabaseHas('admin_audit_events', ['report_id' => $report->id, 'action' => 'publication.monetary_revoked']);
    }

    public function test_authorization_requires_admin_and_current_review_version(): void
    {
        $report = $this->report();
        $review = $this->ready($report);
        $payload = [
            'action' => 'authorize_monetary', 'version' => $review->version, 'confirmation' => '1',
            'reason' => 'Explicit monetary permission for aggregate statistics.',
            'monetary_authorization_basis' => 'Explicit separate permission source for this amount.',
        ];
        $this->actingAs($report->user)->postJson(route('admin.publication.update', $report), $payload)->assertForbidden();
        try {
            app(AdminPublicationService::class)->handle($report, $report->user, 'authorize_monetary', $payload, $review->version);
            $this->fail('The service must enforce administrator authority independently.');
        } catch (AuthorizationException) {
            $this->assertNull($review->refresh()->monetary_authorized_at);
        }
        $this->actingAs($this->admin)->postJson(route('admin.publication.update', $report), $payload)->assertRedirect();
        $this->postJson(route('admin.publication.update', $report), $payload)->assertUnprocessable()->assertJsonValidationErrors('version');
    }

    public function test_bilingual_admin_controls_offer_explicit_monetary_permission_only_after_publication_and_allow_withdrawal(): void
    {
        $report = $this->report();
        $url = route('admin.publication.show', $report);
        $this->actingAs($this->admin)->get($url)->assertOk()
            ->assertDontSee('id="authorize-monetary-form"', false)
            ->assertDontSee('id="revoke-monetary-form"', false);
        $review = $this->ready($report);
        foreach (['en', 'bn'] as $locale) {
            $this->withSession(['locale' => $locale])->get($url)->assertOk()
                ->assertSee(__('admin.publication.monetary.heading', [], $locale))
                ->assertSee(__('admin.publication.monetary.help', [], $locale))
                ->assertSee(__('admin.publication.monetary.not_recorded', [], $locale))
                ->assertSee('6789.12 BDT')
                ->assertSee('id="authorize-monetary-form"', false)
                ->assertSee('name="monetary_authorization_basis"', false)
                ->assertDontSee('id="revoke-monetary-form"', false);
        }
        $this->post(route('admin.publication.update', $report), [
            'action' => 'authorize_monetary', 'version' => $review->version,
            'confirmation' => '1', 'reason' => 'Reviewed separate monetary permission for aggregate use.',
            'monetary_authorization_basis' => 'Explicit permission source for the private monetary amount.',
        ])->assertRedirect($url);
        $review->refresh();
        $this->assertSame('6789.12', $review->aggregate_bribe_amount);
        $this->get($url)->assertOk()->assertSee('id="revoke-monetary-form"', false);
        $report->forceFill(['status' => ReportStatus::Rejected])->save();
        $this->get($url)->assertOk()->assertDontSee('id="authorize-monetary-form"', false)
            ->assertSee('id="revoke-monetary-form"', false);
        $this->post(route('admin.publication.update', $report), [
            'action' => 'revoke_monetary', 'version' => $review->version,
            'confirmation' => '1', 'reason' => 'Withdraw separate monetary permission for this report.',
        ])->assertRedirect($url);
        $this->assertNull($review->refresh()->monetary_authorized_at);
        $this->assertNull($review->aggregate_bribe_amount);
    }

    public function test_snapshot_and_permission_details_do_not_leak_into_public_views_serialization_or_audit_states(): void
    {
        $report = $this->report();
        $this->ready($report);
        $review = $this->act($report, 'authorize_monetary');
        foreach (['aggregate_bribe_amount', 'monetary_authorization_basis', 'monetary_authorized_by', 'monetary_authorized_at'] as $field) {
            $this->assertArrayNotHasKey($field, $review->toArray());
        }
        foreach (['/api/v1/public/reports/'.$report->reference, '/public-reports/'.$report->reference, '/api/v1/public/reports', '/public-reports'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('6789.12')->assertDontSee('aggregate_bribe_amount')
                ->assertDontSee('PRIVATE-MONETARY-PERMISSION-REFERENCE');
        }
        $event = AdminAuditEvent::where('action', 'publication.monetary_authorized')->firstOrFail();
        $this->assertFalse($event->previous_state['monetary_authorized']);
        $this->assertTrue($event->new_state['monetary_authorized']);
        foreach ([$event->previous_state, $event->new_state] as $state) {
            $this->assertArrayNotHasKey('aggregate_bribe_amount', $state);
            $this->assertArrayNotHasKey('monetary_authorization_basis', $state);
            $this->assertStringNotContainsString('6789.12', json_encode($state));
        }
    }
}
