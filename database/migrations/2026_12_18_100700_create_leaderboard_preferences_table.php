<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leaderboard_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            // Privacy-protective default: excluded until explicit opt-in.
            $table->boolean('is_public')->default(false);
            $table->string('public_display_name', 60)->nullable();
            $table->timestamp('consent_recorded_at')->nullable();
            $table->timestamps();

            $table->index(['is_public', 'public_display_name'], 'lb_pref_public_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leaderboard_preferences');
    }
};
