<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moderation_decisions', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('moderation_case_id')
                ->constrained('moderation_cases')
                ->cascadeOnDelete();

            $table->foreignId('report_id')
                ->constrained('reports')
                ->cascadeOnDelete();

            $table->foreignId('administrator_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('action', 40);
            $table->string('previous_visibility', 20);
            $table->string('new_visibility', 20);
            $table->text('decision_reason');

            // Only explicit administrator findings set confirms_violation = true.
            $table->boolean('confirms_violation')->default(false);
            $table->foreignId('target_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('violation_scope', 30)->nullable();
            $table->timestamp('overturned_at')->nullable();

            $table->timestamp('created_at')->useCurrent();

            $table->index(['moderation_case_id', 'created_at'], 'md_case_created_idx');
            $table->index(['target_user_id', 'confirms_violation', 'created_at'], 'md_offender_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moderation_decisions');
    }
};
