<?php

namespace App\Providers;

use App\Services\Evidence\EvidenceVaultService;
use Illuminate\Support\ServiceProvider;

/**
 * Everything the Encrypted Evidence Vault (Member-2) needs to boot.
 * Kept separate from AppServiceProvider so it merges cleanly into the
 * group repository.
 */
class EvidenceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One vault per request, built from config/evidence.php.
        $this->app->scoped(EvidenceVaultService::class, fn () => EvidenceVaultService::fromConfig());
    }
}
