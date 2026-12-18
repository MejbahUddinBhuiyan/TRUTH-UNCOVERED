<?php

use App\Providers\AppServiceProvider;
use App\Providers\CitizenVerificationServiceProvider;
use App\Providers\DuplicateDetectionServiceProvider;
use App\Providers\EvidenceServiceProvider;
use App\Providers\ImpactStoriesServiceProvider;
use App\Providers\ModerationServiceProvider;
use App\Providers\MultiAdminVerificationServiceProvider;
use App\Providers\TrustServiceProvider;

return [
    AppServiceProvider::class,
    DuplicateDetectionServiceProvider::class,
    TrustServiceProvider::class,
    EvidenceServiceProvider::class,
    CitizenVerificationServiceProvider::class,
    ModerationServiceProvider::class,
    MultiAdminVerificationServiceProvider::class,
    ImpactStoriesServiceProvider::class,
];
