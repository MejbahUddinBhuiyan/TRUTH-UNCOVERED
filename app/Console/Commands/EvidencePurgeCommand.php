<?php

namespace App\Console\Commands;

use App\Models\EvidenceItem;
use App\Services\Evidence\EvidenceVaultService;
use Illuminate\Console\Command;

/**
 * Permanently erases evidence that was soft-deleted more than N days ago.
 */
class EvidencePurgeCommand extends Command
{
    protected $signature = 'evidence:purge
        {--days=30 : Retention period after soft delete}
        {--dry-run : Only list what would be erased}';

    protected $description = 'Permanently erase soft-deleted evidence after the retention period';

    public function handle(EvidenceVaultService $vault): int
    {
        $days = max(1, (int) $this->option('days'));

        $items = EvidenceItem::onlyTrashed()
            ->where('deleted_at', '<=', now()->subDays($days))
            ->get();

        foreach ($items as $item) {
            $this->line(($this->option('dry-run') ? 'Would erase ' : 'Erased ').$item->uuid);

            if (! $this->option('dry-run')) {
                $vault->purge($item);
            }
        }

        $this->info("{$items->count()} item(s) ".($this->option('dry-run') ? 'eligible.' : 'erased.'));

        return self::SUCCESS;
    }
}
