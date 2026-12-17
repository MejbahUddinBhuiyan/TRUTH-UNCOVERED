<?php

namespace Tests\Feature\Reports;

use App\Enums\CaseStage;
use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Models\Institution;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReportWebTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $report = Report::factory()->draft()->create();

        $this->get('/reports')->assertRedirect(route('login'));
        $this->get('/reports/create')->assertRedirect(route('login'));
        $this->get("/reports/{$report->uuid}")->assertRedirect(route('login'));
        $this->get("/reports/{$report->uuid}/edit")->assertRedirect(route('login'));
    }

    public function test_citizen_can_save_incomplete_draft_and_prevent_duplicates(): void
    {
        $user = User::factory()->create();
        $clientDraftUuid = (string) Str::uuid();

        $this->actingAs($user)
            ->post('/reports', [
                'action' => 'draft',
                'client_draft_uuid' => $clientDraftUuid,
                'title' => 'Fictional incomplete draft',
                'category' => ReportCategory::Bribery->value,
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('reports', 1);

        // Retrying with the same client_draft_uuid must update, not duplicate.
        $this->actingAs($user)
            ->post('/reports', [
                'action' => 'draft',
                'client_draft_uuid' => $clientDraftUuid,
                'title' => 'Fictional incomplete draft updated',
                'category' => ReportCategory::Bribery->value,
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('reports', 1);
        $report = Report::firstOrFail();

        $this->assertSame('Fictional incomplete draft updated', $report->title);
        $this->assertSame(ReportStatus::Draft, $report->status);
        $this->assertNull($report->reference);
        $this->assertNull($report->submitted_at);
        $this->assertNull($report->effectiveCaseStage());
    }

    public function test_citizen_can_submit_complete_report_and_see_confirmation(): void
    {
        $user = User::factory()->create();
        $institution = Institution::factory()->create([
            'name' => 'Example Upazila Office (Fictional)',
            'division' => 'Dhaka',
            'district' => 'Gazipur',
        ]);

        $response = $this->actingAs($user)->post('/reports', [
            'action' => 'submit',
            'title' => 'Fictional irregular service fee',
            'category' => ReportCategory::Bribery->value,
            'description' => 'Fictional detailed narrative explaining an irregular fee request at a local service counter.',
            'incident_date' => now()->subDays(2)->format('Y-m-d'),
            'incident_time' => '10:30',
            'division' => 'Dhaka',
            'district' => 'Gazipur',
            'upazila_or_location' => 'Tongi Station Road',
            'institution_id' => $institution->id,
            'identity_preference' => 'anonymous',
        ]);

        $report = Report::firstOrFail();
        $response->assertRedirect(route('reports.confirmation', $report));

        $this->assertSame(ReportStatus::Submitted, $report->status);
        $this->assertSame(CaseStage::Received, $report->case_stage);
        $this->assertSame(0, $report->case_stage_version);
        $this->assertNotNull($report->submitted_at);
        $this->assertMatchesRegularExpression('/^TU-REP-\d{4}-000001$/', $report->reference);
        $this->assertSame($institution->name, $report->institution_name);
        $this->assertDatabaseCount('report_status_histories', 2);

        $this->actingAs($user)
            ->get(route('reports.confirmation', $report))
            ->assertOk()
            ->assertSee($report->reference);
    }

    public function test_submit_validation_rejects_incomplete_or_mismatched_data_and_status_spoofing(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/reports', [
                'action' => 'submit',
                'title' => 'Bad',
                'division' => 'Dhaka',
                'district' => 'Sylhet',
                'incident_date' => now()->addDays(2)->format('Y-m-d'),
                'status' => 'verified',
            ])
            ->assertSessionHasErrors([
                'title',
                'category',
                'description',
                'incident_date',
                'district',
                'identity_preference',
                'status',
            ]);

        $this->assertDatabaseCount('reports', 0);
    }

    public function test_citizen_can_edit_and_delete_draft_but_not_submitted_report(): void
    {
        $user = User::factory()->create();
        $draft = Report::factory()->for($user)->draft()->create([
            'title' => 'Original draft title',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
        ]);

        $this->actingAs($user)
            ->patch("/reports/{$draft->uuid}", [
                'action' => 'draft',
                'title' => 'Updated draft title',
            ])
            ->assertRedirect(route('reports.edit', $draft));

        $this->assertSame('Updated draft title', $draft->refresh()->title);

        $this->actingAs($user)
            ->post("/reports/{$draft->uuid}/submit")
            ->assertRedirect(route('reports.confirmation', $draft));

        $this->assertSame(ReportStatus::Submitted, $draft->refresh()->status);

        // Editing or deleting after submission must be blocked.
        $this->actingAs($user)
            ->get("/reports/{$draft->uuid}/edit")
            ->assertRedirect(route('reports.show', $draft));

        $this->actingAs($user)
            ->patch("/reports/{$draft->uuid}", ['title' => 'Tampered'])
            ->assertRedirect(route('reports.show', $draft));

        $this->assertSame('Updated draft title', $draft->refresh()->title);

        $this->actingAs($user)
            ->delete("/reports/{$draft->uuid}")
            ->assertRedirect(route('reports.show', $draft));

        $this->assertNotSoftDeleted($draft);

        // Unsubmitted draft can be deleted.
        $deletable = Report::factory()->for($user)->draft()->create();
        $this->actingAs($user)
            ->delete("/reports/{$deletable->uuid}")
            ->assertRedirect(route('reports.index'));

        $this->assertSoftDeleted($deletable);
    }

    public function test_user_cannot_access_or_modify_another_users_report(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $report = Report::factory()->for($owner)->draft()->create([
            'title' => 'Private owner draft',
        ]);

        $this->actingAs($other)->get('/reports')
            ->assertOk()
            ->assertDontSee('Private owner draft');

        $this->actingAs($other)->get("/reports/{$report->uuid}")->assertForbidden();
        $this->actingAs($other)->get("/reports/{$report->uuid}/edit")->assertForbidden();
        $this->actingAs($other)->patch("/reports/{$report->uuid}", ['title' => 'Hijack'])->assertForbidden();
        $this->actingAs($other)->post("/reports/{$report->uuid}/submit")->assertForbidden();
        $this->actingAs($other)->delete("/reports/{$report->uuid}")->assertForbidden();
    }

    public function test_my_reports_supports_search_filter_and_pagination(): void
    {
        $user = User::factory()->create();
        Report::factory()->for($user)->count(10)->submitted()->create(['category' => ReportCategory::Hazard->value]);
        $target = Report::factory()->for($user)->submitted('TU-REP-2026-000777')->create([
            'title' => 'Unique Canal Encroachment',
            'category' => ReportCategory::LandGrabbing->value,
        ]);

        $this->actingAs($user)
            ->get('/reports?search=000777&category=Land+Grabbing')
            ->assertOk()
            ->assertSee('Unique Canal Encroachment')
            ->assertSee($target->reference);
    }
}
