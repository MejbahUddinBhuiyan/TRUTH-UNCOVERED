<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_badges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('badge_id')->constrained('badges')->cascadeOnDelete();
            // "{user_id}:{badge_id}" while active (revoked_at is null); NULL once revoked.
            $table->string('active_lock_badge_key', 80)->nullable()->unique();
            $table->timestamp('earned_at');
            $table->timestamp('revoked_at')->nullable();
            $table->text('revocation_reason')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'revoked_at'], 'user_badges_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_badges');
    }
};
