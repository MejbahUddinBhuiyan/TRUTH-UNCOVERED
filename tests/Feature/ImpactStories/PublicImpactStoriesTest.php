<?php

namespace Tests\Feature\ImpactStories;

use App\Models\ImpactStory;
use App\Services\ImpactStories\ImpactStoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicImpactStoriesTest extends TestCase
{
    use Concerns, RefreshDatabase;

    public function test_listing_search_filters_and_pagination(): void
    {
        $water = $this->publishedStory();
        $light = $this->publishedStory(['title_en' => 'Streetlights fixed on a fictional road', 'category' => 'Other', 'location_en' => 'Rajshahi district']);

        $this->get(route('impact-stories.index'))->assertOk()->assertSee('Community water point restored')->assertSee('Streetlights fixed');
        $this->get(route('impact-stories.index', ['search' => 'Streetlights']))->assertSee('Streetlights fixed')->assertDontSee('Community water point restored');
        $this->get(route('impact-stories.index', ['category' => 'Other']))->assertSee('Streetlights fixed')->assertDontSee('Community water point restored');
        $this->get(route('impact-stories.index', ['location' => 'Khulna district']))->assertSee('Community water point restored')->assertDontSee('Streetlights fixed');
        $this->get(route('impact-stories.index', ['outcome_type' => 'process_improved']))->assertDontSee('Community water point restored');
        $this->get(route('impact-stories.index', ['category' => 'Not a category']))->assertSessionHasErrors('category');

        for ($i = 0; $i < 9; $i++) {
            $this->publishedStory(['title_en' => 'Fictional extra story number '.$i]);
        }
        $page1 = $this->get(route('impact-stories.index'))->assertOk();
        $this->assertSame(9, $page1->viewData('stories')->count());
        $this->assertSame(11, $page1->viewData('stories')->total());
        $this->get(route('impact-stories.index', ['page' => 2]))->assertOk();
    }

    public function test_non_public_states_are_never_listed_or_reachable(): void
    {
        $service = app(ImpactStoryService::class);
        $report = $this->closedReport();
        $this->approvedOutcome($report);
        $author = $this->admin('Author');
        $draft = $service->create($report, $author, $this->storyData(['title_en' => 'Secret draft title here']));
        $this->get(route('impact-stories.index'))->assertDontSee('Secret draft title here');
        $this->get(route('impact-stories.show', $draft->slug))->assertNotFound();

        $pending = $service->submit($draft, $author, $draft->version);
        $this->get(route('impact-stories.show', $pending->slug))->assertNotFound();
        $approved = $service->review($pending, $this->admin('Reviewer'), ImpactStory::APPROVED, null, $pending->version, true);
        $this->get(route('impact-stories.show', $approved->slug))->assertNotFound();

        // Even signed-in administrators cannot preview through the public URL.
        $this->actingAs($author)->get(route('impact-stories.show', $approved->slug))->assertNotFound();
        $this->get('/impact-stories/'.$approved->uuid)->assertNotFound();
    }

    public function test_detail_page_shows_public_content_only_with_metadata_and_share_links(): void
    {
        $story = $this->publishedStory();
        $report = $story->report;
        $response = $this->get(route('impact-stories.show', $story->slug))->assertOk();

        $canonical = route('impact-stories.show', $story->slug);
        $response->assertSee('Community water point restored')
            ->assertSee('<link rel="canonical" href="'.$canonical.'">', false)
            ->assertSee('property="og:title" content="Community water point restored"', false)
            ->assertSee('property="og:url" content="'.$canonical.'"', false)
            ->assertSee('https://www.facebook.com/sharer/sharer.php?u='.rawurlencode($canonical), false)
            ->assertSee('https://www.linkedin.com/sharing/share-offsite/?url='.rawurlencode($canonical), false)
            ->assertSee('https://wa.me/?text=', false)
            ->assertSee('data-share-copy', false)
            ->assertSee('data-share-native', false)
            ->assertSee('data-outcome-card', false)
            ->assertSee('The fictional water point is working again.');

        foreach ([$report->reference, $report->uuid, $story->uuid, 'Private Reporter Person', $report->user->email, $report->description,
            'PRIVATE-OUTCOME-NOTE', 'PRIVATE-DOC-42', $report->title] as $private) {
            $response->assertDontSee($private);
        }
        $this->assertStringContainsString('must-revalidate', $response->headers->get('Cache-Control'));
    }

    public function test_bangla_display_and_navigation(): void
    {
        $story = $this->publishedStory();
        $this->withSession(['locale' => 'bn'])->get(route('impact-stories.show', $story->slug))->assertOk()
            ->assertSee('এলাকার পানির কল আবার চালু')->assertSee('কাল্পনিক পানির কল আবার চালু হয়েছে।')->assertSee('সমস্যা');
        $this->withSession(['locale' => 'bn'])->get(route('impact-stories.index'))->assertOk()->assertSee('পরিবর্তনের গল্প');
        $this->get(route('home'))->assertSee(route('impact-stories.index'), false);
    }

    public function test_script_injection_is_escaped(): void
    {
        $story = $this->publishedStory(['title_en' => '<script>alert(1)</script> Fixed', 'summary_en' => '"><img src=x onerror=alert(2)>']);
        $response = $this->get(route('impact-stories.show', $story->slug))->assertOk();
        $response->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('<img src=x onerror=alert(2)>', false);
        $response->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    public function test_related_stories_exclude_withdrawn_ones(): void
    {
        $main = $this->publishedStory();
        $other = $this->publishedStory(['title_en' => 'Another fictional hazard outcome']);
        $this->get(route('impact-stories.show', $main->slug))->assertSee('Another fictional hazard outcome');

        app(ImpactStoryService::class)->withdraw($other, $this->admin(), 'Withdrawn for renewed fictional review.', $other->version);
        $this->get(route('impact-stories.show', $main->slug))->assertDontSee('Another fictional hazard outcome');
    }
}
