<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class TrustMakeAdmin extends Command
{
    protected $signature = 'trust:make-admin
                            {email : Email of an existing registered user}
                            {--revoke : Remove admin rights instead}';

    protected $description = 'Give (or remove) Trust Score administrator rights';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('No user with that email. Register the account first.');

            return self::FAILURE;
        }

        $user->forceFill(['is_admin' => ! $this->option('revoke')])->save();

        $this->info($user->is_admin
            ? "{$user->email} is now a Trust Score administrator."
            : "{$user->email} is no longer an administrator.");

        return self::SUCCESS;
    }
}
