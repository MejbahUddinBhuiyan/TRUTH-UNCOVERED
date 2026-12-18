<?php

namespace Tests\Feature\ImpactStories;

use App\Enums\ReportStatus;
use App\Models\CaseOutcome;
use App\Models\ImpactStory;
use App\Models\Report;
use App\Models\User;
use App\Services\ImpactStories\CaseOutcomeService;
use App\Services\ImpactStories\ImpactStoryService;

trait Concerns
{
    protected function admin(string $name = 'Fictional Admin'): User
    {
        return User::factory()->admin()->create(['name' => $name]);
    }

    protected function closedReport(array $attributes = []): Report
    {
        $owner = User::factory()->create(['name' => 'Private Reporter Person']);

        return Report::factory()->underReview()->create(array_merge(['user_id' => $owner->id, 'status' => ReportStatus::Closed, 'category' => 'Hazard'], $attributes));
    }

    protected function approvedOutcome(Report $report, ?User $recorder = null, ?User $verifier = null): CaseOutcome
    {
        $service = app(CaseOutcomeService::class);
        $outcome = $service->record($report, $recorder ?? $this->admin('Recorder'), [
            'outcome_type' => 'service_restored', 'outcome_date' => now()->subDays(3)->toDateString(),
            'internal_explanation' => 'PRIVATE-OUTCOME-NOTE confirmed by the fictional office.',
            'supporting_reference' => 'PRIVATE-DOC-42',
            'public_summary_en' => 'The fictional water point is working again.', 'public_summary_bn' => 'কাল্পনিক পানির কল আবার চালু হয়েছে।',
        ], null);

        return $service->verify($outcome, $verifier ?? $this->admin('Verifier'), true, null, $outcome->version);
    }

    /** @return array<string, mixed> */
    protected function storyData(array $overrides = []): array
    {
        return array_merge([
            'category' => 'Hazard', 'location_en' => 'Khulna district', 'location_bn' => 'খুলনা জেলা',
            'outcome_date' => now()->subDays(3)->toDateString(),
            'title_en' => 'Community water point restored', 'title_bn' => 'এলাকার পানির কল আবার চালু',
            'summary_en' => 'A fictional water point works again.', 'summary_bn' => 'একটি কাল্পনিক পানির কল আবার চালু।',
            'challenge_en' => 'The water point was dry.', 'challenge_bn' => 'পানির কল শুকনো ছিল।',
            'action_en' => 'The authority repaired the line.', 'action_bn' => 'কর্তৃপক্ষ লাইন মেরামত করে।',
            'outcome_en' => 'Water supply was restored.', 'outcome_bn' => 'পানি সরবরাহ ফিরে এসেছে।',
            'impact_en' => 'Families no longer walk far for water.', 'impact_bn' => 'পরিবারগুলোকে আর দূরে যেতে হয় না।',
            'privacy_checklist' => array_fill_keys(ImpactStory::CHECKLIST, '1'),
        ], $overrides);
    }

    protected function publishedStory(array $overrides = [], ?Report $report = null): ImpactStory
    {
        $report ??= $this->closedReport();
        $this->approvedOutcome($report);
        $author = $this->admin('Author');
        $reviewer = $this->admin('Reviewer');
        $service = app(ImpactStoryService::class);
        $story = $service->create($report, $author, $this->storyData($overrides));
        $story = $service->submit($story, $author, $story->version);
        $story = $service->review($story, $reviewer, ImpactStory::APPROVED, null, $story->version, true);

        return $service->publish($story, $reviewer, $story->version);
    }
}
