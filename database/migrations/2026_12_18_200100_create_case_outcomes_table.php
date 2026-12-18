<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Documented case outcomes for Impact Stories. Deliberately separate from
 * `verified_case_outcomes` (trust-score input) so neither feature changes the other.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('case_outcomes', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('report_id')->unique()->constrained('reports')->cascadeOnDelete();
            $table->string('outcome_type', 40);
            $table->date('outcome_date');
            // Private: never rendered publicly.
            $table->text('internal_explanation');
            $table->string('supporting_reference', 190)->nullable();
            // Approved public wording.
            $table->text('public_summary_en');
            $table->text('public_summary_bn')->nullable();
            $table->string('verification_status', 20)->default('pending')->index();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->string('verification_note', 1000)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('case_outcomes');
    }
};
