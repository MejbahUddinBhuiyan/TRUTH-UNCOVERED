<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moderation_cases', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();

            $table->foreignId('report_id')
                ->constrained('reports')
                ->cascadeOnDelete();

            $table->string('status', 30)->default('pending_review');
            $table->string('priority', 20)->default('normal');

            $table->unsignedInteger('eligible_flag_count')->default(0);
            $table->unsignedInteger('threshold_at_creation')->default(3);

            $table->foreignId('assigned_admin_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            // Enforces at most one unresolved moderation case per report across MySQL & SQLite.
            $table->unsignedBigInteger('active_lock_report_id')->nullable()->unique('mc_active_report_uq');
            $table->unsignedInteger('version')->default(1);

            $table->timestamp('queued_at')->useCurrent();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'priority', 'queued_at'], 'mc_queue_lookup_idx');
            $table->index(['report_id', 'status'], 'mc_report_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moderation_cases');
    }
};
