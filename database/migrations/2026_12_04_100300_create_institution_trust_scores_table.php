<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institution_trust_scores', function (Blueprint $table) {
            $table->id();

            $table->foreignId('institution_id')
                ->unique('its_institution_unique')
                ->constrained('institutions')
                ->cascadeOnDelete();

            // Public score. NULL whenever status is not "scored".
            $table->decimal('score', 5, 2)->nullable();

            // Smoothed estimate kept for admins and the audit trail,
            // even when there is not enough data to publish it.
            $table->decimal('estimate', 5, 2)->nullable();
            $table->decimal('outcome_score', 5, 2)->nullable();
            $table->decimal('responsiveness_score', 5, 2)->nullable();

            $table->string('status', 20)->default('no_data');

            $table->unsignedInteger('eligible_case_count')->default(0);
            $table->unsignedInteger('resolved_count')->default(0);
            $table->unsignedInteger('partially_resolved_count')->default(0);
            $table->unsignedInteger('unresolved_count')->default(0);
            $table->unsignedInteger('response_sample_count')->default(0);
            $table->decimal('average_response_days', 6, 2)->nullable();

            $table->string('calculation_version', 20);
            $table->timestamp('calculated_at');

            $table->timestamps();

            $table->index(['status', 'score'], 'its_status_score_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institution_trust_scores');
    }
};
