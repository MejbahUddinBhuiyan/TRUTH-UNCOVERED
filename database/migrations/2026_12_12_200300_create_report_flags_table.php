<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_flags', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('report_id')
                ->constrained('reports')
                ->cascadeOnDelete();

            $table->foreignId('flagged_by_user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->foreignId('moderation_case_id')
                ->nullable()
                ->constrained('moderation_cases')
                ->nullOnDelete();

            $table->string('reason', 60);
            $table->string('additional_details', 1000)->nullable();
            $table->string('review_status', 20)->default('pending');

            // Set to "{report_id}:{user_id}" while active (pending), NULL once reviewed/withdrawn.
            $table->string('active_lock_token', 80)->nullable()->unique('rf_active_flag_uq');

            $table->foreignId('reviewed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();

            $table->timestamps();

            $table->index(['report_id', 'review_status'], 'rf_report_status_idx');
            $table->index(['flagged_by_user_id', 'created_at'], 'rf_flagger_created_idx');
            $table->index(['reason', 'review_status'], 'rf_reason_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_flags');
    }
};
