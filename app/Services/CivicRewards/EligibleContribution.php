<?php

namespace App\Services\CivicRewards;

use App\Enums\CivicContributionType;

readonly class EligibleContribution
{
    public function __construct(
        public int $userId,
        public CivicContributionType $type,
        public string $reference,
        public bool $isApproved,
        public ?int $approvedByAdminId = null,
        public ?string $reason = null,
    ) {}
}
