<?php

namespace Tests\Feature\LegalAwareness;

use App\Models\Article;
use App\Models\ContributorApproval;
use App\Models\User;
use Database\Seeders\LegalAwarenessDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegalAwarenessDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_optional_demo_seeder_is_idempotent_and_creates_only_fictional_drafts(): void
    {
        $author = User::factory()->create();
        ContributorApproval::query()->create([
            'user_id' => $author->getKey(),
            'approved_at' => now(),
        ]);
        $seeder = app(LegalAwarenessDemoSeeder::class);

        $seeder->run();
        $seeder->run();

        $this->assertSame(12, Article::query()->count());
        $this->assertSame(12, Article::query()->where('status', Article::DRAFT)->whereNull('published_at')->count());
        $this->assertSame(12, Article::query()->where('slug', 'like', 'fictional-demo-%')->count());
        $this->assertStringContainsString('Fictional demonstration content', Article::query()->firstOrFail()->body_en);
    }
}
