<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Writes IDENTITY_VERIFICATION_KEY into .env (Member-3).
 * Separate from APP_KEY and EVIDENCE_MASTER_KEY. Never replaces an existing
 * key without --force, because that makes stored NID images unreadable.
 */
class VerificationKeyCommand extends Command
{
    protected $signature = 'verification:key
        {--show : Print a new key instead of writing it}
        {--force : Replace an existing key (stored NID images become unreadable)}';

    protected $description = 'Generate the identity verification encryption key in .env';

    public function handle(): int
    {
        $key = 'base64:'.base64_encode(random_bytes(32));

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
        $hasKey = preg_match('/^IDENTITY_VERIFICATION_KEY=(.+)$/m', $contents, $match) === 1 && trim($match[1]) !== '';

        if ($hasKey && ! $this->option('force')) {
            $this->warn('IDENTITY_VERIFICATION_KEY already exists. Nothing changed.');

            return self::SUCCESS;
        }

        $line = 'IDENTITY_VERIFICATION_KEY='.$key;
        $contents = preg_match('/^IDENTITY_VERIFICATION_KEY=.*$/m', $contents) === 1
            ? (string) preg_replace('/^IDENTITY_VERIFICATION_KEY=.*$/m', $line, $contents)
            : rtrim($contents).PHP_EOL.PHP_EOL.$line.PHP_EOL;

        file_put_contents($envPath, $contents);

        $this->info('Identity verification key written to .env. Back it up; never commit it.');
        $this->line('If config is cached, run: php artisan config:clear');

        return self::SUCCESS;
    }
}
