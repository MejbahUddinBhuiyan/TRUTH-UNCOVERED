<?php

namespace App\Console\Commands;

use App\Services\CitizenVerification\VerificationRetentionService;
use Illuminate\Console\Command;

/**
 * Erases NID images whose retention period has ended (Member-3).
 * Scheduled daily in routes/console.php. Safe to run repeatedly.
 */
class VerificationPurgeDocumentsCommand extends Command
{
    protected $signature = 'verification:purge-documents {--dry-run : Only count eligible documents}';

    protected $description = 'Erase identity verification documents after their retention period';

    public function handle(VerificationRetentionService $retention): int
    {
        $result = $retention->purge((bool) $this->option('dry-run'));

        $this->line("Eligible: {$result['eligible']}, erased: {$result['erased']}, failed: {$result['failed']}"
            .($this->option('dry-run') ? ' (dry run, nothing removed)' : ''));

        return $result['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
