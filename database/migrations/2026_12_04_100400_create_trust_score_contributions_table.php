<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trust_score_contributions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('institution_trust_score_id')
                ->constrained('institution_trust_scores', 'id', 'tsc_score_fk')
                ->cascadeOnDelete();

            $table->foreignId('institution_id')
                ->constrained('institutions', 'id', 'tsc_institution_fk')
                ->cascadeOnDelete();

            $table->foreignId('verified_case_outcome_id')
                ->constrained('verified_case_outcomes', 'id', 'tsc_outcome_fk')
                ->cascadeOnDelete();

            $table->uuid('case_uuid');
            $table->string('outcome', 30);
            $table->decimal('outcome_points', 6, 2);
            $table->unsignedSmallInteger('response_days')->nullable();
            $table->decimal('response_points', 6, 2)->nullable();

            $table->string('calculation_version', 20);

            $table->timestamps();

            // One case can contribute to an institution's score only once.
            $table->unique(['institution_id', 'case_uuid'], 'tsc_inst_case_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trust_score_contributions');
    }
};
