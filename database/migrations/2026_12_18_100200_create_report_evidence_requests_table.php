<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_evidence_requests', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('report_id')->constrained('reports')->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            // Citizen-facing request text.
            $table->string('title', 160);
            $table->text('instructions');
            // Administrator-only note. Never shown to citizens or emailed.
            $table->text('internal_note')->nullable();
            $table->date('due_date')->nullable();
            $table->string('status', 20)->default('pending')->index();
            // Equals report_id while the request is pending or responded; NULL otherwise.
            // The unique index guarantees one open request per report.
            $table->unsignedBigInteger('active_lock')->nullable()->unique();
            $table->text('response_text')->nullable();
            $table->unsignedInteger('response_evidence_count')->default(0);
            $table->timestamp('responded_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->string('close_reason', 1000)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->index(['report_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_evidence_requests');
    }
};
