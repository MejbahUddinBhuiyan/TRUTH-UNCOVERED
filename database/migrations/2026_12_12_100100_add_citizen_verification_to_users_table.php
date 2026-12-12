<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Anonymous Reporting and Verified Citizen Badge (Member-3).
 *
 * citizen_verified_at is a CACHE of the authoritative approved row in
 * citizen_verification_requests. It is written only inside the same database
 * transaction as an approval or revocation, never from user input, and it is
 * completely separate from email_verified_at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('citizen_verified_at')->nullable()->after('email_verified_at');
            $table->index('citizen_verified_at', 'users_citizen_verified_idx');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('users_citizen_verified_idx');
            $table->dropColumn('citizen_verified_at');
        });
    }
};
