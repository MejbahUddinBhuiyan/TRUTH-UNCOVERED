<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Generates a Sanctum Bearer token for Postman / API testing of Report Making endpoints.
 */
class ReportTokenCommand extends Command
{
    protected $signature = 'report:token {email : Email of an existing citizen account}';

    protected $description = 'Create a Sanctum API token for Report Making Postman testing';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('No user found with that email.');

            return self::FAILURE;
        }

        $token = $user->createToken('postman-report-making')->plainTextToken;

        $this->line('');
        $this->info('Sanctum Bearer token (copy the entire line below):');
        $this->line($token);
        $this->line('');
        $this->comment("User: {$user->name} ({$user->email})");

        return self::SUCCESS;
    }
}
