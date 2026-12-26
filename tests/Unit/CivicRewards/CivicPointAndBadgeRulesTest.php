<?php

namespace Tests\Unit\CivicRewards;

use App\Enums\CivicContributionType;
use App\Models\User;
use App\Services\CivicRewards\BadgeEvaluationService;
use App\Services\CivicRewards\EducationalArticleContributionBridge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CivicPointAndBadgeRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_configured_point_values_and_badge_catalog_thresholds(): void
    {
        $this->assertSame(10, CivicContributionType::ApprovedFollowUp->points());
        $this->assertSame(25, CivicContributionType::ApprovedArticle->points());
        $this->assertSame(0, CivicContributionType::AdminAdjustment->points());

        $service = app(BadgeEvaluationService::class);
        $service->ensureCatalogSeeded();
        $service->ensureCatalogSeeded();

        $user = User::factory()->create();
        $metrics = $service->metricsForUser($user);

        $this->assertSame(0, $metrics['civic_points']);
        $this->assertSame(0, $metrics['approved_contributions']);

        $summary = $service->profileSummary($user);
        $this->assertCount(6, array_merge($summary['earned'], $summary['locked']));
        $this->assertSame('first_contribution', $summary['next_achievement']['badge']->code);
        $this->assertSame(0, $summary['next_achievement']['percent']);
    }

    public function test_educational_article_bridge_produces_valid_eligible_contribution_dto(): void
    {
        $bridge = new EducationalArticleContributionBridge(
            authorUserId: 42,
            articleUuid: 'art-uuid-1234',
            isApprovedAndPublished: true,
            approvedByAdminId: 1,
            reason: 'Peer-reviewed public rights guide published.',
        );

        $dto = $bridge->toEligibleContribution();

        $this->assertSame(42, $dto->userId);
        $this->assertSame(CivicContributionType::ApprovedArticle, $dto->type);
        $this->assertSame('art-uuid-1234', $dto->reference);
        $this->assertTrue($dto->isApproved);
    }
}
