<?php

namespace Tests\Feature\Trust;

use App\Models\Institution;
use App\Models\TrustScoreAuditLog;
use App\Models\User;
use App\Models\VerifiedCaseOutcome;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminApiTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsAdmin(): User
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        return $admin;
    }

    public function test_guests_get_401(): void
    {
        $institution = Institution::factory()->create();

        $this->postJson("/api/v1/admin/institutions/{$institution->uuid}/trust/recalculate")->assertUnauthorized();
        $this->postJson('/api/v1/admin/institutions', [])->assertUnauthorized();
        $this->postJson('/api/v1/admin/outcome-fixtures', [])->assertUnauthorized();
    }

    public function test_ordinary_users_get_403_and_change_nothing(): void
    {
        $institution = Institution::factory()->create();
        $outcome = VerifiedCaseOutcome::factory()->for($institution)->create();
        $logs = TrustScoreAuditLog::count();

        Sanctum::actingAs(User::factory()->create());

        $this->postJson("/api/v1/admin/institutions/{$institution->uuid}/trust/recalculate")->assertForbidden();
        $this->getJson("/api/v1/admin/institutions/{$institution->uuid}/trust/audit-logs")->assertForbidden();
        $this->patchJson("/api/v1/admin/institutions/{$institution->uuid}", ['name' => 'Hacked'])->assertForbidden();
        $this->patchJson("/api/v1/admin/outcome-fixtures/{$outcome->id}", ['outcome' => 'unresolved'])->assertForbidden();
        $this->deleteJson("/api/v1/admin/outcome-fixtures/{$outcome->id}")->assertForbidden();

        $this->assertSame($logs, TrustScoreAuditLog::count());
        $this->assertNotSame('Hacked', $institution->fresh()->name);
        $this->assertSame('resolved', $outcome->fresh()->outcome->value);
    }

    public function test_admin_can_recalculate_and_an_audit_log_is_written(): void
    {
        $admin = $this->actingAsAdmin();
        $institution = Institution::factory()->create();
        VerifiedCaseOutcome::factory()->for($institution)->count(5)->resolved()->create();

        $this->postJson("/api/v1/admin/institutions/{$institution->uuid}/trust/recalculate")
            ->assertOk()
            ->assertJsonPath('data.trust.status', 'scored')
            ->assertJsonPath('data.trust.score', 70)
            ->assertJsonPath('data.changed', false);

        $log = TrustScoreAuditLog::latest('id')->first();
        $this->assertSame('manual_api', $log->reason);
        $this->assertSame($admin->id, $log->triggered_by);

        $this->getJson("/api/v1/admin/institutions/{$institution->uuid}/trust/audit-logs")
            ->assertOk()
            ->assertJsonPath('data.0.reason', 'manual_api');
    }

    public function test_admin_can_create_and_update_institutions(): void
    {
        $this->actingAsAdmin();

        $uuid = $this->postJson('/api/v1/admin/institutions', [
            'name' => 'Imaginary Test Office',
            'category' => 'public_service',
            'division' => 'Khulna',
            'district' => 'Jashore',
        ])->assertCreated()->assertJsonPath('data.trust.status', 'no_data')->json('data.uuid');

        $this->patchJson("/api/v1/admin/institutions/{$uuid}", ['name' => 'Renamed Office'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed Office');
    }

    public function test_district_must_belong_to_division(): void
    {
        $this->actingAsAdmin();

        $this->postJson('/api/v1/admin/institutions', [
            'name' => 'Mismatch Office',
            'category' => 'health',
            'division' => 'Sylhet',
            'district' => 'Gazipur',
        ])->assertStatus(422)->assertJsonValidationErrors('district');
    }

    public function test_admin_fixture_crud_triggers_recalculation(): void
    {
        $this->actingAsAdmin();
        $institution = Institution::factory()->create();

        $id = $this->postJson('/api/v1/admin/outcome-fixtures', [
            'institution_uuid' => $institution->uuid,
            'verification_state' => 'verified',
            'outcome' => 'resolved',
            'effective_date' => now()->subDay()->toDateString(),
            'response_days' => 4,
        ])->assertCreated()->assertJsonPath('data.eligible', true)->json('data.id');

        $this->assertSame(1, $institution->trustScore()->first()->resolved_count);

        $this->patchJson("/api/v1/admin/outcome-fixtures/{$id}", ['outcome' => 'unresolved'])->assertOk();
        $this->assertSame(1, $institution->trustScore()->first()->unresolved_count);

        $this->deleteJson("/api/v1/admin/outcome-fixtures/{$id}")->assertNoContent();
        $this->assertSame(0, $institution->trustScore()->first()->eligible_case_count);
    }

    public function test_unverified_fixture_cannot_have_a_final_outcome(): void
    {
        $this->actingAsAdmin();
        $institution = Institution::factory()->create();

        $this->postJson('/api/v1/admin/outcome-fixtures', [
            'institution_uuid' => $institution->uuid,
            'verification_state' => 'unverified',
            'outcome' => 'unresolved',
            'effective_date' => now()->toDateString(),
        ])->assertStatus(422)->assertJsonValidationErrors('outcome');
    }

    public function test_make_admin_command(): void
    {
        $user = User::factory()->create(['email' => 'someone@example.test']);

        $this->artisan('trust:make-admin', ['email' => 'someone@example.test'])->assertSuccessful();
        $this->assertTrue($user->fresh()->isAdmin());

        $this->artisan('trust:make-admin', ['email' => 'someone@example.test', '--revoke' => true])->assertSuccessful();
        $this->assertFalse($user->fresh()->isAdmin());
    }

    public function test_is_admin_cannot_be_mass_assigned(): void
    {
        $this->post('/register', [
            'name' => 'Sneaky',
            'email' => 'sneaky@example.test',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'is_admin' => 1,
        ]);

        $this->assertFalse((bool) User::where('email', 'sneaky@example.test')->value('is_admin'));
    }
}
