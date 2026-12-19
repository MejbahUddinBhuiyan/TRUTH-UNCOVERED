<?php

use App\Providers\AppServiceProvider;
use App\Providers\CitizenVerificationServiceProvider;
use App\Providers\CivicRewardsServiceProvider;
use App\Providers\DuplicateDetectionServiceProvider;
use App\Providers\EvidenceServiceProvider;
use App\Providers\TrustServiceProvider;

return [
    AppServiceProvider::class,
    DuplicateDetectionServiceProvider::class,
    TrustServiceProvider::class,
    EvidenceServiceProvider::class,
    CitizenVerificationServiceProvider::class,
    CivicRewardsServiceProvider::class,
];
