<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Prints a Sanctum token for Postman testing of the admin API.
 */
class TrustAdminToken extends Command
{
    protected $signature = 'trust:token {email : Email of an existing user}';

    protected $description = 'Create a Sanctum API token for Postman testing';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('No user with that email.');

            return self::FAILURE;
        }

        $token = $user->createToken('postman-trust')->plainTextToken;

        $this->line('');
        $this->info('Bearer token (copy everything on the next line):');
        $this->line($token);
        $this->line('');
        $this->comment($user->isAdmin()
            ? 'This user IS an admin: admin endpoints will return 200.'
            : 'This user is NOT an admin: admin endpoints will return 403.');

        return self::SUCCESS;
    }
}
