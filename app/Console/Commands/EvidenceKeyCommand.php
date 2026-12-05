<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Generates EVIDENCE_MASTER_KEY and writes it into .env (like key:generate).
 *
 * Refuses to replace an existing key unless --force is given, because a new
 * key makes every file already in the vault permanently unreadable.
 */
class EvidenceKeyCommand extends Command
{
    protected $signature = 'evidence:key
        {--show : Print a new key instead of writing it to .env}
        {--force : Replace an existing key (existing evidence becomes unreadable)}';

    protected $description = 'Generate the Evidence Vault master key in .env';

    public function handle(): int
    {
        $key = 'base64:'.base64_encode(random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES));

        if ($this->option('show')) {
            $this->line($key);

            return self::SUCCESS;
        }

        $envPath = $this->laravel->environmentFilePath();

        if (! is_file($envPath)) {
            $this->error('.env not found. Run: Copy-Item .env.example .env');

            return self::FAILURE;
        }

        $contents = (string) file_get_contents($envPath);
        $hasKey = preg_match('/^EVIDENCE_MASTER_KEY=(.+)$/m', $contents, $match) === 1
            && trim($match[1]) !== '';

        if ($hasKey && ! $this->option('force')) {
            $this->warn('EVIDENCE_MASTER_KEY already exists. Nothing changed.');
            $this->line('Replacing it makes all stored evidence unreadable. Use --force only on an empty vault.');

            return self::SUCCESS;
        }

        $line = 'EVIDENCE_MASTER_KEY='.$key;

        $contents = preg_match('/^EVIDENCE_MASTER_KEY=.*$/m', $contents) === 1
            ? (string) preg_replace('/^EVIDENCE_MASTER_KEY=.*$/m', $line, $contents)
            : rtrim($contents).PHP_EOL.PHP_EOL.$line.PHP_EOL;

        file_put_contents($envPath, $contents);

        $this->info('Evidence master key written to .env.');
        $this->line('Back it up somewhere safe and never commit or share it.');
        $this->line('If config is cached, run: php artisan config:clear');

        return self::SUCCESS;
    }
}
