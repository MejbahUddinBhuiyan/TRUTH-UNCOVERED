<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trust_score_audit_logs', function (Blueprint $table) {
            $table->id();

            $table->foreignId('institution_id')
                ->constrained('institutions', 'id', 'tsal_institution_fk')
                ->cascadeOnDelete();

            $table->foreignId('triggered_by')
                ->nullable()
                ->constrained('users', 'id', 'tsal_user_fk')
                ->nullOnDelete();

            $table->string('reason', 60);

            $table->json('previous_result')->nullable();
            $table->json('new_result');

            $table->boolean('changed')->default(true);

            $table->string('calculation_version', 20);

            $table->timestamps();

            $table->index(['institution_id', 'created_at'], 'tsal_inst_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trust_score_audit_logs');
    }
};
