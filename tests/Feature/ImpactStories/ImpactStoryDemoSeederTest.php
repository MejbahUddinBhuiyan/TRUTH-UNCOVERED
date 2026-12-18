<?php

namespace Tests\Feature\ImpactStories;

use App\Models\ImpactStory;
use Database\Seeders\ImpactStoryDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImpactStoryDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_stories_in_every_state_and_is_idempotent(): void
    {
        $this->seed(ImpactStoryDemoSeeder::class);
        $this->seed(ImpactStoryDemoSeeder::class);

        $this->assertSame(13, ImpactStory::query()->count());
        $this->assertEqualsCanonicalizing(ImpactStory::STATUSES, ImpactStory::query()->distinct()->pluck('status')->all());
        $this->assertSame(7, ImpactStory::query()->publiclyVisible()->count());
        $this->get(route('impact-stories.index'))->assertOk()->assertSee('Damaged public walkway repaired');
        $this->withSession(['locale' => 'bn'])->get(route('impact-stories.index'))->assertOk()->assertSee('ক্ষতিগ্রস্ত ফুটপাত মেরামত');
    }
}
