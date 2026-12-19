<?php

namespace App\Providers;

use App\Services\CitizenVerification\NidDocumentStorageService;
use App\Services\CitizenVerification\NidImageInspector;
use Illuminate\Support\ServiceProvider;

/**
 * Bootstraps Anonymous Reporting and Verified Citizen Badge (Member-3).
 * Kept separate from other providers so it merges cleanly.
 */
class CitizenVerificationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(NidDocumentStorageService::class, fn () => NidDocumentStorageService::fromConfig());
        $this->app->scoped(NidImageInspector::class, fn () => NidImageInspector::fromConfig());
    }
}
