<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Auditable relationship created only by an administrator's "confirm".
        // Reports are never merged or deleted.
        Schema::create('duplicate_report_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_a_id')->constrained('reports')->cascadeOnDelete();
            $table->foreignId('report_b_id')->constrained('reports')->cascadeOnDelete();
            $table->foreignId('match_id')->constrained('duplicate_report_matches')->cascadeOnDelete();
            $table->foreignId('linked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note');
            $table->timestamp('linked_at');
            $table->timestamps();

            $table->unique(['report_a_id', 'report_b_id'], 'drl_pair_uq');
            $table->unique('match_id', 'drl_match_uq');
        });

        // Append-only audit trail of every administrator action.
        Schema::create('duplicate_review_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('match_id')->constrained('duplicate_report_matches')->cascadeOnDelete();
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 30);
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24)->nullable();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['match_id', 'created_at'], 'dre_match_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('duplicate_review_events');
        Schema::dropIfExists('duplicate_report_links');
    }
};
