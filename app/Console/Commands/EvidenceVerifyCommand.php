<?php

namespace App\Console\Commands;

use App\Models\EvidenceItem;
use App\Services\Evidence\EvidenceVaultService;
use Illuminate\Console\Command;

/**
 * Chain-of-custody check: decrypts every stored file, verifies all
 * authentication tags and compares the SHA-256 recorded at upload time.
 */
class EvidenceVerifyCommand extends Command
{
    protected $signature = 'evidence:verify {uuid? : Check only this evidence item}';

    protected $description = 'Verify integrity of encrypted evidence files';

    public function handle(EvidenceVaultService $vault): int
    {
        $query = EvidenceItem::query()->orderBy('id');

        if ($uuid = $this->argument('uuid')) {
            $query->where('uuid', $uuid);
        }

        $failed = 0;
        $checked = 0;

        $query->each(function (EvidenceItem $item) use ($vault, &$failed, &$checked): void {
            $checked++;
            $result = $vault->verifyIntegrity($item);

            if ($result['ok']) {
                $this->line("<info>OK</info>       {$item->uuid}  {$item->kind->value}  {$item->humanSize()}");
            } else {
                $failed++;
                $this->line("<error>FAILED</error>   {$item->uuid}  reason: {$result['reason']}");
            }
        });

        $this->newLine();
        $this->line("Checked: {$checked}, failed: {$failed}");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
