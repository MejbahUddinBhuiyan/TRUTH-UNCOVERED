<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_moderation_actions', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->foreignId('administrator_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('related_moderation_case_id')
                ->nullable()
                ->constrained('moderation_cases')
                ->nullOnDelete();

            $table->string('action_type', 45);
            $table->text('reason');

            $table->timestamp('starts_at')->useCurrent();
            $table->timestamp('expires_at')->nullable();

            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->text('revocation_reason')->nullable();

            $table->timestamps();

            $table->index(['user_id', 'action_type', 'revoked_at'], 'uma_user_active_idx');
            $table->index(['expires_at', 'revoked_at'], 'uma_expiry_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_moderation_actions');
    }
};
