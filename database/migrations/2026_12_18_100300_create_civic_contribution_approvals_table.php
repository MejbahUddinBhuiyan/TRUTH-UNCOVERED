<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('civic_contribution_approvals', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('contribution_type', 40);
            $table->string('contribution_reference', 80);
            $table->string('approval_status', 24)->default('pending');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->foreignId('invalidated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('invalidated_at')->nullable();
            $table->text('invalidation_reason')->nullable();
            $table->boolean('reapproval_blocked')->default(false);
            $table->timestamps();

            $table->unique(['contribution_type', 'contribution_reference'], 'civic_contrib_type_ref_unique');
            $table->index(['user_id', 'approval_status'], 'civic_contrib_user_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('civic_contribution_approvals');
    }
};
