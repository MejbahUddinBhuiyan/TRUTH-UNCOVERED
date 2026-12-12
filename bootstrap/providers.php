<?php

use App\Providers\AppServiceProvider;
use App\Providers\TrustServiceProvider;

return [
    AppServiceProvider::class,
    \App\Providers\DuplicateDetectionServiceProvider::class,
    TrustServiceProvider::class,
];
