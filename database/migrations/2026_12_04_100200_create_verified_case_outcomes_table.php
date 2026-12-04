<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * DEVELOPMENT STAND-IN.
 *
 * This table imitates what the group's real Report Making and
 * Case Review modules will eventually provide: one row per case
 * outcome linked to an institution. See docs/trust/INTEGRATION.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verified_case_outcomes', function (Blueprint $table) {
            $table->id();

            // Stable identifier of the underlying case. NOT unique on
            // purpose: duplicate fixtures share a case_uuid and the
            // engine must count each case only once.
            $table->uuid('case_uuid');

            $table->foreignId('institution_id')
                ->constrained('institutions')
                ->cascadeOnDelete();

            $table->string('verification_state', 30)->default('unverified');
            $table->string('outcome', 30)->default('pending');

            $table->date('effective_date');

            // Days from the case being opened to the institution's first
            // documented response. Null when no response is recorded.
            $table->unsignedSmallInteger('response_days')->nullable();

            $table->string('review_note', 255)->nullable();

            $table->foreignId('reviewed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            // Every row created by this module is synthetic demo data.
            $table->boolean('is_synthetic')->default(true);

            $table->timestamps();

            $table->index('case_uuid', 'vco_case_uuid_idx');
            $table->index(
                ['institution_id', 'verification_state', 'outcome'],
                'vco_inst_state_outcome_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('verified_case_outcomes');
    }
};
