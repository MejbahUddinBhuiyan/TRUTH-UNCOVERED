<?php

namespace Tests\Feature\Reports;

use App\Enums\CaseStage;
use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Models\Institution;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_api_requests_return_401(): void
    {
        $report = Report::factory()->draft()->create();

        $this->getJson('/api/v1/reports/my')->assertUnauthorized();
        $this->postJson('/api/v1/reports', [])->assertUnauthorized();
        $this->getJson("/api/v1/reports/{$report->uuid}")->assertUnauthorized();
        $this->patchJson("/api/v1/reports/{$report->uuid}", [])->assertUnauthorized();
        $this->deleteJson("/api/v1/reports/{$report->uuid}")->assertUnauthorized();
        $this->postJson("/api/v1/reports/{$report->uuid}/submit")->assertUnauthorized();
    }

    public function test_citizen_can_create_draft_update_and_submit_via_api(): void
    {
        $user = User::factory()->create();
        $institution = Institution::factory()->create([
            'division' => 'Sylhet',
            'district' => 'Sylhet',
        ]);

        Sanctum::actingAs($user);

        // 1. Create draft
        $createResponse = $this->postJson('/api/v1/reports', [
            'title' => 'Fictional API draft report',
            'category' => ReportCategory::Corruption->value,
            'division' => 'Sylhet',
            'district' => 'Sylhet',
            'institution_uuid' => $institution->uuid,
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.reference', null)
            ->assertJsonPath('data.is_editable', true);

        $uuid = $createResponse->json('data.uuid');

        // 2. Update draft
        $this->patchJson("/api/v1/reports/{$uuid}", [
            'description' => 'Fictional full incident description provided during draft update before final submission.',
            'incident_date' => now()->subDay()->format('Y-m-d'),
            'identity_preference' => 'pseudonymous',
        ])
            ->assertOk()
            ->assertJsonPath('data.identity_preference', 'pseudonymous');

        // 3. Submit draft
        $submitResponse = $this->postJson("/api/v1/reports/{$uuid}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.is_editable', false)
            ->assertJsonPath('data.is_deletable', false)
            ->assertJsonStructure([
                'message',
                'data' => [
                    'uuid',
                    'reference',
                    'title',
                    'category',
                    'description',
                    'incident_date',
                    'division',
                    'district',
                    'institution',
                    'identity_preference',
                    'status',
                    'submitted_at',
                    'timeline',
                ],
            ]);

        $reference = $submitResponse->json('data.reference');
        $this->assertMatchesRegularExpression('/^TU-REP-\d{4}-000001$/', $reference);
        $submitted = Report::where('uuid', $uuid)->firstOrFail();
        $this->assertSame(CaseStage::Received, $submitted->case_stage);
        $this->assertSame(0, $submitted->case_stage_version);

        // 4. Duplicate submission must return 409 Conflict and preserve original reference.
        $this->postJson("/api/v1/reports/{$uuid}/submit")
            ->assertStatus(409);

        $this->assertSame($reference, Report::where('uuid', $uuid)->value('reference'));

        // 5. Updating or deleting a submitted report returns 409 Conflict.
        $this->patchJson("/api/v1/reports/{$uuid}", ['title' => 'Edited after submit'])
            ->assertStatus(409);
        $this->deleteJson("/api/v1/reports/{$uuid}")
            ->assertStatus(409);
    }

    public function test_api_direct_submission_and_status_spoofing_protection(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        // Attempting to set status=verified must fail with 422.
        $this->postJson('/api/v1/reports', [
            'submit' => true,
            'title' => 'Attempt status escalation',
            'category' => ReportCategory::Bribery->value,
            'description' => 'Fictional test attempting to pass verified status directly.',
            'incident_date' => now()->subDay()->format('Y-m-d'),
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'identity_preference' => 'anonymous',
            'status' => 'verified',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);

        // Valid direct submission succeeds with status=submitted.
        $this->postJson('/api/v1/reports', [
            'submit' => true,
            'title' => 'Direct submission sample',
            'category' => ReportCategory::Extortion->value,
            'description' => 'Fictional direct submission with all mandatory fields present and valid.',
            'incident_date' => now()->subDay()->format('Y-m-d'),
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'identity_preference' => 'anonymous',
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', ReportStatus::Submitted->value);
    }

    public function test_api_my_reports_and_ownership_isolation(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $ownReport = Report::factory()->for($owner)->submitted('TU-REP-2026-000010')->create([
            'title' => 'Owner API Report',
        ]);
        Report::factory()->for($other)->submitted('TU-REP-2026-000011')->create([
            'title' => 'Other User Report',
        ]);

        Sanctum::actingAs($owner);

        $this->getJson('/api/v1/reports/my')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.uuid', $ownReport->uuid)
            ->assertJsonMissing(['title' => 'Other User Report']);

        $this->getJson("/api/v1/reports/{$ownReport->uuid}")
            ->assertOk()
            ->assertJsonPath('data.reference', 'TU-REP-2026-000010');

        // Switch to another user and verify 403 Forbidden.
        Sanctum::actingAs($other);

        $this->getJson("/api/v1/reports/{$ownReport->uuid}")->assertForbidden();
        $this->patchJson("/api/v1/reports/{$ownReport->uuid}", ['title' => 'Hijack'])->assertForbidden();
        $this->deleteJson("/api/v1/reports/{$ownReport->uuid}")->assertForbidden();
        $this->postJson("/api/v1/reports/{$ownReport->uuid}/submit")->assertForbidden();
    }

    public function test_owner_can_delete_draft_via_api(): void
    {
        $user = User::factory()->create();
        $draft = Report::factory()->for($user)->draft()->create();

        Sanctum::actingAs($user);

        $this->deleteJson("/api/v1/reports/{$draft->uuid}")
            ->assertNoContent();

        $this->assertSoftDeleted($draft);
    }
}
