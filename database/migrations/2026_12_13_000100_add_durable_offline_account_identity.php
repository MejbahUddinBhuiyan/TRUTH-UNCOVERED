<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->uuid('offline_account_id')->nullable()->unique();
            $table->timestamp('offline_access_revoked_at')->nullable();
        });
        DB::table('users')->select('id')->orderBy('id')->chunkById(100, function ($users): void {
            foreach ($users as $user) {
                DB::table('users')->where('id', $user->id)->update(['offline_account_id' => (string) Str::uuid()]);
            }
        });
        Schema::create('offline_recovery_keys', function (Blueprint $table): void {
            $table->string('id', 32)->primary();
            $table->char('key_id', 64);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // These identifiers and the key registry must outlive encrypted browser data.
        throw new LogicException('Offline identities must be preserved; use a forward migration.');
    }
};
