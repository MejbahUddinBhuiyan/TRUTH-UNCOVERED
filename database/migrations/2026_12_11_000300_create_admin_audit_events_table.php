<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_audit_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('report_id')->nullable()->constrained('reports')->nullOnDelete();
            $table->string('action', 80);
            $table->string('subject_type', 40)->default('report');
            $table->string('subject_id', 80);
            $table->string('subject_reference', 80)->nullable();
            $table->json('previous_state')->nullable();
            $table->json('new_state');
            $table->text('reason');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['action', 'created_at'], 'aae_action_created_idx');
            $table->index(['actor_id', 'created_at'], 'aae_actor_created_idx');
            $table->index(['report_id', 'created_at'], 'aae_report_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_audit_events');
    }
};
