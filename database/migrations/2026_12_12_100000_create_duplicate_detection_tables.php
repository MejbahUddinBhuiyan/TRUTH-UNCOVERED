<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('duplicate_detection_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained('reports')->cascadeOnDelete();
            // sha256 of the comparable content; same content => same run (idempotency)
            $table->char('input_fingerprint', 64);
            $table->string('processing_status', 20)->default('pending');
            $table->unsignedInteger('candidate_count')->default(0);
            $table->unsignedInteger('match_count')->default(0);
            $table->unsignedInteger('attempt_count')->default(0);
            $table->string('model_name', 120)->nullable();
            $table->string('model_version', 120)->nullable();
            $table->string('scoring_version', 40)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->string('safe_error_code', 40)->nullable();
            $table->timestamps();

            $table->unique(['report_id', 'input_fingerprint'], 'ddr_report_fingerprint_uq');
            $table->index('processing_status', 'ddr_status_idx');
        });

        Schema::create('duplicate_report_matches', function (Blueprint $table) {
            $table->id();
            // Canonical order: report_a_id < report_b_id (prevents A-B and B-A rows)
            $table->foreignId('report_a_id')->constrained('reports')->cascadeOnDelete();
            $table->foreignId('report_b_id')->constrained('reports')->cascadeOnDelete();
            $table->foreignId('detection_run_id')->nullable()
                ->constrained('duplicate_detection_runs')->nullOnDelete();

            $table->decimal('text_similarity', 5, 4);
            $table->decimal('location_similarity', 5, 4)->nullable();
            $table->decimal('distance_km', 8, 3)->nullable();
            $table->decimal('time_similarity', 5, 4)->nullable();
            $table->decimal('overall_similarity', 5, 4);
            $table->json('match_reason_codes');

            $table->string('review_status', 24)->default('pending_review');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->unique(['report_a_id', 'report_b_id'], 'drm_pair_uq');
            $table->index(['review_status', 'overall_similarity'], 'drm_status_score_idx');
            $table->index('report_b_id', 'drm_report_b_idx');
        });

        // MySQL enforces canonical ordering and the self-match ban in the
        // database too. (SQLite, used by tests, cannot ALTER ADD CONSTRAINT;
        // the model guards the same rule there.)
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE duplicate_report_matches ADD CONSTRAINT drm_pair_order_ck CHECK (report_a_id < report_b_id)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('duplicate_report_matches');
        Schema::dropIfExists('duplicate_detection_runs');
    }
};
