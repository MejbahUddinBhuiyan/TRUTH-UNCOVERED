<?php

namespace Tests\Feature;

use App\Models\OfflineDraft;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OfflineDraftModificationTest extends TestCase
{
    use RefreshDatabase;

    private function createDraft(User $user): OfflineDraft
    {
        return $user->offlineDrafts()->create([
            'client_uuid' => (string) Str::uuid(),
            'client_version' => 1,
            'payload' => [
                'title' => 'Original fictional hazard',
                'description' => 'Original description',
                'category' => 'Hazard',
                'location' => [
                    'division' => 'Dhaka',
                    'district' => 'Dhaka',
                ],
            ],
            'status' => 'synced',
            'last_synced_at' => now(),
        ]);
    }

    public function test_owner_can_update_a_draft(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $draft = $this->createDraft($user);

        $this->patchJson(
            "/api/v1/offline-drafts/{$draft->client_uuid}",
            [
                'client_version' => 2,
                'payload' => [
                    'description' => 'Updated description',
                    'location' => [
                        'district' => 'Gazipur',
                    ],
                ],
            ]
        )
            ->assertOk()
            ->assertJsonPath('result', 'updated')
            ->assertJsonPath('data.client_version', 2)
            ->assertJsonPath(
                'data.payload.description',
                'Updated description'
            )
            ->assertJsonPath(
                'data.payload.title',
                'Original fictional hazard'
            )
            ->assertJsonPath(
                'data.payload.location.district',
                'Gazipur'
            );

        $this->assertDatabaseHas('offline_drafts', [
            'id' => $draft->id,
            'client_version' => 2,
        ]);

        $raw = DB::table('offline_drafts')
            ->where('id', $draft->id)
            ->value('payload');

        $this->assertStringNotContainsString(
            'Updated description',
            $raw
        );
    }

    public function test_repeated_identical_patch_is_unchanged(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $draft = $this->createDraft($user);

        $this->patchJson(
            "/api/v1/offline-drafts/{$draft->client_uuid}",
            [
                'client_version' => 1,
                'payload' => [
                    'title' => 'Original fictional hazard',
                ],
            ]
        )
            ->assertOk()
            ->assertJsonPath('result', 'unchanged');
    }

    public function test_old_and_conflicting_versions_are_rejected(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $draft = $this->createDraft($user);

        $this->patchJson(
            "/api/v1/offline-drafts/{$draft->client_uuid}",
            [
                'client_version' => 2,
                'payload' => [
                    'title' => 'New title',
                ],
            ]
        )->assertOk();

        $this->patchJson(
            "/api/v1/offline-drafts/{$draft->client_uuid}",
            [
                'client_version' => 1,
                'payload' => [
                    'title' => 'Old title',
                ],
            ]
        )->assertStatus(409);

        $this->patchJson(
            "/api/v1/offline-drafts/{$draft->client_uuid}",
            [
                'client_version' => 2,
                'payload' => [
                    'title' => 'Conflicting title',
                ],
            ]
        )->assertStatus(409);

        $this->assertSame(
            'New title',
            $draft->fresh()->payload['title']
        );
    }

    public function test_user_cannot_modify_another_users_draft(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $draft = $this->createDraft($owner);

        Sanctum::actingAs($other);

        $url = "/api/v1/offline-drafts/{$draft->client_uuid}";

        $this->patchJson($url, [
            'client_version' => 2,
            'payload' => ['title' => 'Unauthorized change'],
        ])->assertNotFound();

        $this->deleteJson($url)->assertNotFound();

        $this->assertDatabaseHas('offline_drafts', [
            'id' => $draft->id,
        ]);
    }

    public function test_guest_cannot_update_or_delete(): void
    {
        $uuid = (string) Str::uuid();

        $this->patchJson("/api/v1/offline-drafts/{$uuid}", [
            'client_version' => 2,
            'payload' => ['title' => 'Guest edit'],
        ])->assertUnauthorized();

        $this->deleteJson(
            "/api/v1/offline-drafts/{$uuid}"
        )->assertUnauthorized();
    }

    public function test_submitted_draft_cannot_be_changed(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $draft = $this->createDraft($user);

        $draft->update(['submitted_at' => now()]);

        $url = "/api/v1/offline-drafts/{$draft->client_uuid}";

        $this->patchJson($url, [
            'client_version' => 2,
            'payload' => ['title' => 'New title'],
        ])->assertStatus(409);

        $this->deleteJson($url)->assertStatus(409);

        $this->assertDatabaseHas('offline_drafts', [
            'id' => $draft->id,
        ]);
    }

    public function test_owner_can_delete_an_unsubmitted_draft(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $draft = $this->createDraft($user);

        $url = "/api/v1/offline-drafts/{$draft->client_uuid}";

        $this->deleteJson($url)->assertNoContent();

        $this->assertDatabaseMissing('offline_drafts', [
            'id' => $draft->id,
        ]);

        $this->deleteJson($url)->assertNotFound();
    }

    public function test_invalid_update_is_rejected(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $draft = $this->createDraft($user);

        $this->patchJson(
            "/api/v1/offline-drafts/{$draft->client_uuid}",
            [
                'client_version' => 0,
                'payload' => [
                    'unknown_field' => 'Not allowed',
                ],
            ]
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'client_version',
                'payload',
            ]);
    }
}
