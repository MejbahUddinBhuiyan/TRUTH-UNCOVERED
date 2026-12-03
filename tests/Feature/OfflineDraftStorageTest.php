<?php

namespace Tests\Feature;

use App\Models\OfflineDraft;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class OfflineDraftStorageTest extends TestCase
{
    use RefreshDatabase;

    public function test_draft_is_saved_with_encrypted_content(): void
    {
        $user = User::factory()->create();

        $draft = new OfflineDraft([
            'client_uuid' => (string) Str::uuid(),
            'payload' => [
                'title' => 'Fictional road hazard',
                'description' => 'Example report for testing.',
            ],
            'client_version' => 1,
            'status' => 'synced',
            'last_synced_at' => now(),
        ]);

        $draft->user()->associate($user);
        $draft->save();

        $rawContent = DB::table('offline_drafts')
            ->where('id', $draft->id)
            ->value('payload');

        $this->assertStringNotContainsString(
            'Fictional road hazard',
            $rawContent
        );

        $this->assertSame(
            'Fictional road hazard',
            $draft->fresh()->payload['title']
        );

        $this->assertEquals($user->id, $draft->user->id);

        $this->assertDatabaseHas('offline_drafts', [
            'id' => $draft->id,
            'user_id' => $user->id,
            'status' => 'synced',
        ]);
    }
}
