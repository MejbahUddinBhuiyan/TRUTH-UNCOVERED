<?php

namespace App\Console\Commands;

use App\Services\OfflineRecoveryService;
use Illuminate\Console\Command;
use Throwable;

class ProvisionOfflineRecoveryKey extends Command
{
    protected $signature = 'offline:provision-recovery-key {--new-install : Confirm this installation has never held offline encrypted reports}';

    protected $description = 'Provision the first recovery key for a clean installation; never restore or rotate an established key';

    public function handle(OfflineRecoveryService $recovery): int
    {
        if (! $this->option('new-install')) {
            $this->error('For established installations restore the original key, APP_KEY, and recovery registry. Clean installations require --new-install.');

            return self::FAILURE;
        }
        try {
            $recovery->provisionNewInstallation();
        } catch (Throwable) {
            $this->error('Recovery provisioning failed. Existing material was preserved; restore the original recovery material if this installation is established.');

            return self::FAILURE;
        }
        $this->info('Initial recovery key provisioned. Back up the encrypted private key, protecting APP_KEY, and database recovery registry together.');

        return self::SUCCESS;
    }
}
