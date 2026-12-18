<?php

namespace Tests\Feature\ImpactStories;

use App\Enums\ReportStatus;
use App\Models\AdminAuditEvent;
use App\Models\CaseOutcome;
use App\Models\ImpactStory;
use App\Models\User;
use App\Services\ImpactStories\CaseOutcomeService;
use App\Services\ImpactStories\ImpactStoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ImpactStoryWorkflowTest extends TestCase
{
    use Concerns, RefreshDatabase;

    public function test_outcome_requires_eligible_case_and_independent_verification(): void
    {
        $recorder = $this->admin('Recorder');
        $underReview = $this->closedReport(['status' => ReportStatus::Verified]);
        $this->actingAs($recorder)->post(route('admin.reports.outcome.store', $underReview), [
            'outcome_type' => 'service_restored', 'outcome_date' => now()->toDateString(),
            'internal_explanation' => 'Internal fictional explanation.', 'public_summary_en' => 'Public fictional summary text here.',
        ])->assertSessionHasErrors('outcome_type');

        $report = $this->closedReport();
        $this->post(route('admin.reports.outcome.store', $report), [
            'outcome_type' => 'service_restored', 'outcome_date' => now()->toDateString(),
            'internal_explanation' => 'Internal fictional explanation.', 'public_summary_en' => 'Public fictional summary text here.',
        ])->assertSessionHasNoErrors();
        $outcome = CaseOutcome::query()->sole();
        $this->assertSame('pending', $outcome->verification_status);

        // The recorder cannot verify their own outcome.
        $this->post(route('admin.reports.outcome.verify', $report), ['decision' => 'approve', 'outcome_version' => 1])->assertSessionHasErrors('verification');
        $this->actingAs($this->admin('Verifier'))->post(route('admin.reports.outcome.verify', $report), ['decision' => 'approve', 'outcome_version' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($outcome->fresh()->isApproved());
        $this->assertTrue(AdminAuditEvent::query()->where('action', 'outcome.approved')->exists());
    }

    public function test_ineligible_cases_cannot_get_stories(): void
    {
        $admin = $this->admin();
        $noOutcome = $this->closedReport();
        $this->actingAs($admin)->post(route('admin.impact-stories.store'), $this->storyData(['report' => $noOutcome->uuid]))
            ->assertSessionHasErrors('report');

        $pendingOutcome = $this->closedReport();
        app(CaseOutcomeService::class)->record($pendingOutcome, $admin, [
            'outcome_type' => 'other', 'outcome_date' => now()->toDateString(), 'internal_explanation' => 'Internal note text.', 'public_summary_en' => 'Public summary of the fictional case.',
        ], null);
        $this->post(route('admin.impact-stories.store'), $this->storyData(['report' => $pendingOutcome->uuid]))->assertSessionHasErrors('report');
        $this->assertSame(0, ImpactStory::query()->count());
    }

    public function test_full_lifecycle_with_independent_reviewer(): void
    {
        $report = $this->closedReport();
        $this->approvedOutcome($report);
        $author = $this->admin('Author');
        $reviewer = $this->admin('Reviewer');

        $this->actingAs($author)->post(route('admin.impact-stories.store'), $this->storyData(['report' => $report->uuid, 'intent' => 'draft']))->assertSessionHasNoErrors();
        $story = ImpactStory::query()->sole();
        $this->assertSame('draft', $story->status);

        // Draft editing.
        $this->put(route('admin.impact-stories.update', $story), $this->storyData(['title_en' => 'Water point restored for families', 'version' => 1]))->assertSessionHasNoErrors();
        $this->assertSame('Water point restored for families', $story->fresh()->title_en);

        // A second story for the same case is prevented.
        $this->post(route('admin.impact-stories.store'), $this->storyData(['report' => $report->uuid]))->assertSessionHasErrors('report');

        $this->post(route('admin.impact-stories.submit', $story), ['version' => 2])->assertSessionHasNoErrors();
        $this->assertSame('pending_review', $story->fresh()->status);

        // Author cannot approve their own story, and cannot publish an unreviewed one.
        $this->post(route('admin.impact-stories.review', $story), ['decision' => 'approved', 'privacy_confirmed' => '1', 'version' => 3])->assertSessionHasErrors('decision');
        $this->post(route('admin.impact-stories.publish', $story), ['version' => 3])->assertSessionHasErrors('status');

        $this->actingAs($reviewer)->post(route('admin.impact-stories.review', $story), ['decision' => 'approved', 'version' => 3])->assertSessionHasErrors('privacy_confirmed');
        $this->post(route('admin.impact-stories.review', $story), ['decision' => 'approved', 'privacy_confirmed' => '1', 'version' => 3])->assertSessionHasNoErrors();
        $story->refresh();
        $this->assertSame('approved', $story->status);
        $this->assertSame($story->content_hash, $story->approved_hash);

        $this->post(route('admin.impact-stories.publish', $story), ['version' => 4])->assertSessionHasNoErrors();
        $this->assertSame('published', $story->fresh()->status);
        $this->get(route('impact-stories.show', $story->slug))->assertOk()->assertSee('Water point restored for families');
        foreach (['impact_story.created', 'impact_story.submitted', 'impact_story.approved', 'impact_story.published'] as $action) {
            $this->assertTrue(AdminAuditEvent::query()->where('action', $action)->exists(), $action);
        }
    }

    public function test_changes_requested_and_rejection_paths(): void
    {
        $service = app(ImpactStoryService::class);
        $report = $this->closedReport();
        $this->approvedOutcome($report);
        $author = $this->admin('Author');
        $reviewer = $this->admin('Reviewer');
        $story = $service->create($report, $author, $this->storyData());
        $story = $service->submit($story, $author, $story->version);

        $this->actingAs($reviewer)->post(route('admin.impact-stories.review', $story), ['decision' => 'changes_requested', 'comment' => 'short', 'version' => $story->version])
            ->assertSessionHasErrors('comment');
        $this->post(route('admin.impact-stories.review', $story), ['decision' => 'changes_requested', 'comment' => 'Please make the outcome wording more precise.', 'version' => $story->version])
            ->assertSessionHasNoErrors();
        $story->refresh();
        $this->assertSame('changes_requested', $story->status);
        $this->assertTrue($story->isEditable());

        $story = $service->update($story, $author, $this->storyData(['outcome_en' => 'Water supply was restored on a regular schedule.']), $story->version);
        $story = $service->submit($story, $author, $story->version);
        $story = $service->review($story, $reviewer, ImpactStory::REJECTED, 'The outcome is not supported by records.', $story->version, false);
        $this->assertSame('rejected', $story->status);
        $this->assertNull($story->active_lock);
        $this->get(route('impact-stories.show', $story->slug))->assertNotFound();
    }

    public function test_stale_review_is_rejected(): void
    {
        $service = app(ImpactStoryService::class);
        $report = $this->closedReport();
        $this->approvedOutcome($report);
        $author = $this->admin('Author');
        $story = $service->create($report, $author, $this->storyData());
        $story = $service->submit($story, $author, $story->version);
        $openedVersion = $story->version;

        $service->review($story, $this->admin('Reviewer A'), ImpactStory::CHANGES_REQUESTED, 'Please fix the Bangla summary wording.', $openedVersion, false);
        $this->actingAs($this->admin('Reviewer B'))->post(route('admin.impact-stories.review', $story), ['decision' => 'approved', 'privacy_confirmed' => '1', 'version' => $openedVersion])
            ->assertSessionHasErrors(['version' => __('impact.validation.stale')]);
        $this->assertSame('changes_requested', $story->fresh()->status);
    }

    public function test_submission_requires_both_languages_checklist_and_clean_text(): void
    {
        $service = app(ImpactStoryService::class);
        $report = $this->closedReport();
        $this->approvedOutcome($report);
        $author = $this->admin('Author');

        $story = $service->create($report, $author, $this->storyData(['title_bn' => '', 'privacy_checklist' => ['no_reporter_identity' => '1']]));
        try {
            $service->submit($story, $author, $story->version);
            $this->fail('Expected validation failure');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('title_bn', $exception->errors());
        }

        $story = $service->update($story, $author, $this->storyData(), $story->version);
        foreach ([
            ['challenge_en' => 'Reported as '.$report->reference.' by a citizen.'],
            ['challenge_en' => 'Private Reporter Person raised the issue.'],
            ['challenge_en' => 'Call 01712345678 for details.'],
            ['challenge_en' => 'Contact someone@example.test now.'],
            ['challenge_en' => 'A payment of 5,000 taka was demanded.'],
            ['challenge_bn' => '৫০০০ টাকা চাওয়া হয়েছিল।'],
        ] as $leak) {
            $story = $service->update($story, $author, $this->storyData($leak), $story->version);
            try {
                $service->submit($story, $author, $story->version);
                $this->fail('Expected privacy failure for '.json_encode($leak));
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('privacy', $exception->errors());
            }
        }
    }

    public function test_material_edit_after_approval_is_impossible_and_outcome_change_unpublishes(): void
    {
        $story = $this->publishedStory();
        $author = $story->author;

        // Approved/published content cannot be edited in place.
        $this->actingAs($author)->get(route('admin.impact-stories.edit', $story))->assertNotFound();
        $this->put(route('admin.impact-stories.update', $story), $this->storyData(['title_en' => 'Changed after approval', 'version' => $story->version]))
            ->assertSessionHasErrors('title_en');

        // A tampered database row (content no longer matches the approved hash) is never public.
        ImpactStory::query()->whereKey($story->id)->update(['title_en' => 'Tampered title']);
        $this->get(route('impact-stories.show', $story->slug))->assertNotFound();
        ImpactStory::query()->whereKey($story->id)->update(['title_en' => 'Community water point restored']);
        $this->get(route('impact-stories.show', $story->slug))->assertOk();

        // Changing the documented outcome pulls the story back for re-review.
        $outcome = $story->caseOutcome;
        app(CaseOutcomeService::class)->record($story->report, $this->admin('Editor'), [
            'outcome_type' => 'other', 'outcome_date' => now()->toDateString(), 'internal_explanation' => 'Revised internal explanation.',
            'public_summary_en' => 'Revised public summary for the fictional case.',
        ], $outcome->version);
        $story->refresh();
        $this->assertSame('draft', $story->status);
        $this->get(route('impact-stories.show', $story->slug))->assertNotFound();
    }

    public function test_withdraw_and_archive_remove_public_access_and_case_invalidation_hides_story(): void
    {
        $story = $this->publishedStory();
        $admin = $this->admin('Publisher');
        $this->get(route('impact-stories.index'))->assertSee('Community water point restored');

        $this->actingAs($admin)->post(route('admin.impact-stories.withdraw', $story), ['reason' => 'short', 'version' => $story->version])->assertSessionHasErrors('reason');
        $this->post(route('admin.impact-stories.withdraw', $story), ['reason' => 'Outcome under renewed review by the authority.', 'version' => $story->version])->assertSessionHasNoErrors();
        $story->refresh();
        $this->assertSame('draft', $story->status);
        $this->assertNull($story->approved_hash);
        auth()->logout();
        $this->get(route('impact-stories.show', $story->slug))->assertNotFound();
        $this->get(route('impact-stories.index'))->assertDontSee('Community water point restored');
        $this->assertTrue(AdminAuditEvent::query()->where('action', 'impact_story.withdrawn')->exists());

        $second = $this->publishedStory(['title_en' => 'Streetlights fixed on a fictional road']);
        $this->get(route('impact-stories.show', $second->slug))->assertOk();
        // Underlying case is deleted: the story disappears automatically.
        $second->report->delete();
        $this->get(route('impact-stories.show', $second->slug))->assertNotFound();

        $third = $this->publishedStory(['title_en' => 'Bus shelter repaired fictional']);
        $this->actingAs($admin)->post(route('admin.impact-stories.archive', $third), ['reason' => 'Archived as part of fictional clean-up.', 'version' => $third->version])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get(route('impact-stories.show', $third->slug))->assertNotFound();
    }

    public function test_citizens_and_guests_cannot_use_admin_story_routes(): void
    {
        $story = $this->publishedStory();
        $citizen = User::factory()->create();
        $this->get(route('admin.impact-stories.index'))->assertRedirect(route('login'));
        $this->actingAs($citizen)->get(route('admin.impact-stories.index'))->assertForbidden();
        $this->post(route('admin.impact-stories.withdraw', $story), ['reason' => 'Citizen trying to withdraw.', 'version' => $story->version])->assertForbidden();
        $this->assertSame('published', $story->fresh()->status);
    }

    public function test_admin_pages_render_in_both_languages(): void
    {
        $story = $this->publishedStory();
        $admin = $this->admin();
        foreach (['en' => 'Impact Stories', 'bn' => 'পরিবর্তনের গল্প'] as $locale => $heading) {
            $this->actingAs($admin)->withSession(['locale' => $locale]);
            $this->get(route('admin.impact-stories.index'))->assertOk()->assertSee($heading);
            $this->get(route('admin.impact-stories.show', $story))->assertOk()->assertSee('PRIVATE-OUTCOME-NOTE');
            $this->get(route('admin.impact-stories.create'))->assertOk();
            $this->get(route('admin.reports.show', $story->report))->assertOk()->assertSee('id="documented-outcome"', false);
        }
    }
}
