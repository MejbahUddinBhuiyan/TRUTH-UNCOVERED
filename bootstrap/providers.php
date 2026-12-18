<?php

use App\Providers\AppServiceProvider;
use App\Providers\CitizenVerificationServiceProvider;
use App\Providers\EvidenceServiceProvider;
use App\Providers\TrustServiceProvider;

return [
    AppServiceProvider::class,
    \App\Providers\DuplicateDetectionServiceProvider::class,
    TrustServiceProvider::class,
    EvidenceServiceProvider::class,
    CitizenVerificationServiceProvider::class,
    \App\Providers\MultiAdminVerificationServiceProvider::class,
    \App\Providers\ImpactStoriesServiceProvider::class,
];
