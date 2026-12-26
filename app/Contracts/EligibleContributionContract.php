<?php

namespace App\Contracts;

use App\Services\CivicRewards\EligibleContribution;

interface EligibleContributionContract
{
    public function toEligibleContribution(): EligibleContribution;
}
