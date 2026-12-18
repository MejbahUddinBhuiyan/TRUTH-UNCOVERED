<?php

namespace Tests\Feature\ImpactStories;

use App\Models\ImpactStory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** HTTP-level versions of browser workflows E and F from the specification. */
class EndToEndStoryWorkflowTest extends TestCase
{
    use Concerns, RefreshDatabase;

    public function test_workflow_e_and_f_outcome_story_publish_share_and_withdraw(): void
    {
        $report = $this->closedReport();
        $recorder = $this->admin('Outcome Recorder');
        $this->actingAs($recorder)->post(route('admin.reports.outcome.store', $report), [
            'outcome_type' => 'corrective_action_completed', 'outcome_date' => now()->subDay()->toDateString(),
            'internal_explanation' => 'Confirmed in fictional office letter.', 'public_summary_en' => 'The fictional walkway was repaired.',
        ])->assertSessionHasNoErrors();
        $reviewer = $this->admin('Story Reviewer');
        $this->actingAs($reviewer)->post(route('admin.reports.outcome.verify', $report), ['decision' => 'approve', 'outcome_version' => 1])->assertSessionHasNoErrors();

        $this->actingAs($recorder)->post(route('admin.impact-stories.store'), $this->storyData(['report' => $report->uuid, 'intent' => 'submit']))->assertSessionHasNoErrors();
        $story = ImpactStory::query()->sole();
        $this->assertSame('pending_review', $story->status);

        $this->actingAs($reviewer)->post(route('admin.impact-stories.review', $story), ['decision' => 'approved', 'privacy_confirmed' => '1', 'version' => $story->version])->assertSessionHasNoErrors();
        $this->post(route('admin.impact-stories.publish', $story), ['version' => $story->fresh()->version])->assertSessionHasNoErrors();
        auth()->logout();

        $url = route('impact-stories.show', $story->slug);
        $this->get(route('impact-stories.index'))->assertSee('Community water point restored');
        $this->get($url)->assertOk()->assertSee(rawurlencode($url), false)->assertSee('data-share-copy', false);

        $this->actingAs($reviewer)->post(route('admin.impact-stories.withdraw', $story), ['reason' => 'Withdrawn for workflow F check.', 'version' => $story->fresh()->version])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get(route('impact-stories.index'))->assertDontSee('Community water point restored');
        $this->get($url)->assertNotFound();
    }
}
