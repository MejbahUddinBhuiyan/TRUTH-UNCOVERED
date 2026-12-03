<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OfflineDraftApiTest extends TestCase
{
    use RefreshDatabase;

    private function draftData(): array
    {
        return [
            'client_uuid' => (string) Str::uuid(),
            'client_version' => 1,
            'payload' => [
                'title' => 'Fictional road hazard',
                'description' => 'Example for API testing.',
                'category' => 'Hazard',
                'location' => [
                    'division' => 'Dhaka',
                ],
            ],
        ];
    }

    private function login(): User
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        return $user;
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/v1/offline-drafts')
            ->assertUnauthorized();

        $this->postJson(
            '/api/v1/offline-drafts/sync',
            $this->draftData()
        )->assertUnauthorized();
    }

    public function test_user_can_sync_and_read_an_encrypted_draft(): void
    {
        $this->login();

        $data = $this->draftData();

        $this->postJson('/api/v1/offline-drafts/sync', $data)
            ->assertCreated()
            ->assertJsonPath('result', 'created')
            ->assertJsonPath(
                'data.payload.title',
                'Fictional road hazard'
            );

        $raw = DB::table('offline_drafts')->value('payload');

        $this->assertStringNotContainsString(
            'Fictional road hazard',
            $raw
        );

        $this->getJson('/api/v1/offline-drafts')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson(
            '/api/v1/offline-drafts/'.$data['client_uuid']
        )->assertOk()
            ->assertJsonPath(
                'data.payload.title',
                'Fictional road hazard'
            );
    }

    public function test_repeating_same_sync_is_idempotent(): void
    {
        $this->login();

        $data = $this->draftData();

        $this->postJson('/api/v1/offline-drafts/sync', $data)
            ->assertCreated();

        $this->postJson('/api/v1/offline-drafts/sync', $data)
            ->assertOk()
            ->assertJsonPath('result', 'unchanged');

        $this->assertDatabaseCount('offline_drafts', 1);
    }

    public function test_newer_version_updates_the_draft(): void
    {
        $this->login();

        $data = $this->draftData();

        $this->postJson('/api/v1/offline-drafts/sync', $data)
            ->assertCreated();

        $data['client_version'] = 2;
        $data['payload']['title'] = 'Updated fictional hazard';

        $this->postJson('/api/v1/offline-drafts/sync', $data)
            ->assertOk()
            ->assertJsonPath('result', 'updated')
            ->assertJsonPath('data.client_version', 2);

        $this->assertDatabaseCount('offline_drafts', 1);
    }

    public function test_stale_or_conflicting_versions_are_rejected(): void
    {
        $this->login();

        $data = $this->draftData();
        $data['client_version'] = 2;

        $this->postJson('/api/v1/offline-drafts/sync', $data)
            ->assertCreated();

        $stale = $data;
        $stale['client_version'] = 1;

        $this->postJson('/api/v1/offline-drafts/sync', $stale)
            ->assertStatus(409);

        $conflicting = $data;
        $conflicting['payload']['title'] = 'Different content';

        $this->postJson('/api/v1/offline-drafts/sync', $conflicting)
            ->assertStatus(409);

        $this->assertDatabaseCount('offline_drafts', 1);
    }

    public function test_users_cannot_view_each_others_drafts(): void
    {
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();

        Sanctum::actingAs($firstUser);

        $data = $this->draftData();

        $this->postJson('/api/v1/offline-drafts/sync', $data)
            ->assertCreated();

        Sanctum::actingAs($secondUser);

        $this->getJson('/api/v1/offline-drafts')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson(
            '/api/v1/offline-drafts/'.$data['client_uuid']
        )->assertNotFound();
    }

    public function test_invalid_draft_data_is_rejected(): void
    {
        $this->login();

        $this->postJson('/api/v1/offline-drafts/sync', [
            'client_uuid' => 'invalid-uuid',
            'client_version' => 0,
            'payload' => [],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors([
                'client_uuid',
                'client_version',
                'payload',
            ]);
    }
}
