<?php

namespace Tests\Feature\Trust;

use App\Models\Institution;
use App\Models\VerifiedCaseOutcome;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicApiTest extends TestCase
{
    use RefreshDatabase;

    private function scoredInstitution(array $attributes = [], int $cases = 5): Institution
    {
        $institution = Institution::factory()->create($attributes);
        VerifiedCaseOutcome::factory()->for($institution)->count($cases)->resolved()->respondedIn(30)->create();

        return $institution->refresh();
    }

    public function test_institution_list_is_paginated(): void
    {
        Institution::factory()->count(15)->create();

        $this->getJson('/api/v1/institutions?per_page=10')
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.total', 15)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonStructure(['data' => [['uuid', 'name', 'category', 'division', 'district', 'trust']], 'links', 'meta']);
    }

    public function test_search_and_filters(): void
    {
        Institution::factory()->create(['name' => 'Alpha Land Office', 'division' => 'Dhaka', 'district' => 'Gazipur', 'category' => 'land_office']);
        Institution::factory()->create(['name' => 'Beta Health Centre', 'division' => 'Sylhet', 'district' => 'Sylhet', 'category' => 'health']);

        $this->getJson('/api/v1/institutions?q=Alpha')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Alpha Land Office');
        $this->getJson('/api/v1/institutions?division=Sylhet')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Beta Health Centre');
        $this->getJson('/api/v1/institutions?category=land_office&district=Gazipur')->assertJsonCount(1, 'data');
    }

    public function test_status_filter(): void
    {
        $this->scoredInstitution(['name' => 'Scored One']);
        Institution::factory()->create(['name' => 'Never Calculated']);

        $this->getJson('/api/v1/institutions?status=scored')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Scored One');
        $this->getJson('/api/v1/institutions?status=no_data')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Never Calculated');
    }

    public function test_invalid_parameters_return_422(): void
    {
        $this->getJson('/api/v1/institutions?division=Atlantis&per_page=500&category=bank')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['division', 'per_page', 'category']);
    }

    public function test_inactive_institutions_are_hidden(): void
    {
        $hidden = Institution::factory()->inactive()->create();

        $this->getJson('/api/v1/institutions')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/institutions/'.$hidden->uuid)->assertNotFound();
        $this->getJson('/api/v1/institutions/'.$hidden->uuid.'/trust')->assertNotFound();
    }

    public function test_unknown_institution_returns_404(): void
    {
        $this->getJson('/api/v1/institutions/9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d')->assertNotFound();
    }

    public function test_trust_endpoint_returns_score_and_only_safe_fields(): void
    {
        $institution = $this->scoredInstitution();

        $response = $this->getJson("/api/v1/institutions/{$institution->uuid}/trust")
            ->assertOk()
            ->assertJsonPath('data.trust.status', 'scored')
            ->assertJsonPath('data.trust.eligible_case_count', 5)
            ->assertJsonStructure(['data' => [
                'institution' => ['uuid', 'name', 'division', 'district'],
                'trust' => ['status', 'score', 'eligible_case_count', 'minimum_eligible_cases', 'components',
                    'breakdown' => ['resolved', 'partially_resolved', 'unresolved'],
                    'response' => ['sample_count', 'average_days'], 'calculation_version', 'calculated_at'],
                'notice',
            ]]);

        $json = $response->getContent();
        foreach (['estimate', 'case_uuid', 'review_note', 'reviewed_by', 'verified_case_outcome_id', '"id"'] as $private) {
            $this->assertStringNotContainsString($private, $json, "Public response leaked {$private}");
        }
    }

    public function test_insufficient_data_hides_the_number(): void
    {
        $institution = $this->scoredInstitution(cases: 2);

        $this->getJson("/api/v1/institutions/{$institution->uuid}/trust")
            ->assertOk()
            ->assertJsonPath('data.trust.status', 'insufficient_data')
            ->assertJsonPath('data.trust.score', null)
            ->assertJsonPath('data.trust.components', null)
            ->assertJsonPath('data.trust.cases_needed', 3);
    }

    public function test_methodology_endpoint(): void
    {
        $this->getJson('/api/v1/trust/methodology')
            ->assertOk()
            ->assertJsonPath('data.version', config('trust.version'))
            ->assertJsonPath('data.parameters.outcome.prior_mean', 50)
            ->assertJsonPath('data.parameters.outcome.points.resolved', 100)
            ->assertJsonPath('data.parameters.minimum_eligible_cases', 5)
            ->assertJsonStructure(['data' => ['summary', 'formula', 'eligibility', 'limitations']]);
    }

    public function test_compare_ranks_only_comparable_institutions(): void
    {
        $good = $this->scoredInstitution(['name' => 'Good', 'division' => 'Dhaka', 'district' => 'Dhaka']);
        $weak = Institution::factory()->create(['name' => 'Weak', 'division' => 'Dhaka', 'district' => 'Dhaka']);
        VerifiedCaseOutcome::factory()->for($weak)->count(5)->unresolved()->create();
        $thin = $this->scoredInstitution(['name' => 'Thin', 'division' => 'Dhaka', 'district' => 'Dhaka'], cases: 1);

        $this->getJson('/api/v1/trust/compare?'.http_build_query(['institutions' => [$good->uuid, $weak->uuid, $thin->uuid]]))
            ->assertOk()
            ->assertJsonCount(2, 'data.ranked')
            ->assertJsonPath('data.ranked.0.name', 'Good')
            ->assertJsonPath('data.ranked.0.rank', 1)
            ->assertJsonPath('data.ranked.1.name', 'Weak')
            ->assertJsonPath('data.excluded.0.name', 'Thin')
            ->assertJsonPath('data.excluded.0.excluded_reason', 'insufficient_data');

        $this->getJson('/api/v1/trust/compare?division=Dhaka')->assertOk()->assertJsonCount(2, 'data.ranked');
    }

    public function test_compare_excludes_older_policy_versions(): void
    {
        $a = $this->scoredInstitution();
        $b = $this->scoredInstitution();
        $b->trustScore->update(['calculation_version' => 'v0.9']);

        $this->getJson('/api/v1/trust/compare?'.http_build_query(['institutions' => [$a->uuid, $b->uuid]]))
            ->assertJsonCount(1, 'data.ranked')
            ->assertJsonPath('data.excluded.0.excluded_reason', 'different_policy_version');
    }

    public function test_compare_validates_input(): void
    {
        $this->getJson('/api/v1/trust/compare')->assertStatus(422)->assertJsonValidationErrors('institutions');
        $this->getJson('/api/v1/trust/compare?institutions[]=not-a-uuid&institutions[]=x')->assertStatus(422);
        $this->getJson('/api/v1/trust/compare?institutions[]=9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d')->assertStatus(422);
    }
}
