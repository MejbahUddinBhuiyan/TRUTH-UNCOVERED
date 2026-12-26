<?php

namespace App\Services\CivicRewards;

use App\Contracts\EligibleContributionContract;
use App\Enums\CivicContributionType;

/**
 * Integration adapter for the Educational Articles module (Member-3).
 *
 * The Educational Articles feature does not yet exist in this repository snapshot.
 * When that module is merged, its published/approved EducationalArticle model (or a
 * lightweight wrapper around it) implements EligibleContributionContract and invokes
 * CivicPointService::awardApprovedContribution().
 */
final class EducationalArticleContributionBridge implements EligibleContributionContract
{
    public function __construct(
        private readonly int $authorUserId,
        private readonly string $articleUuid,
        private readonly bool $isApprovedAndPublished,
        private readonly ?int $approvedByAdminId = null,
        private readonly ?string $reason = null,
    ) {}

    public function toEligibleContribution(): EligibleContribution
    {
        return new EligibleContribution(
            userId: $this->authorUserId,
            type: CivicContributionType::ApprovedArticle,
            reference: $this->articleUuid,
            isApproved: $this->isApprovedAndPublished,
            approvedByAdminId: $this->approvedByAdminId,
            reason: $this->reason,
        );
    }
}
