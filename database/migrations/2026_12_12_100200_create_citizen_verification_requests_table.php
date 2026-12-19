<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per Verified Citizen badge request. This table is the authoritative
 * source of verification state; rows are never deleted by the application so
 * decision history is preserved.
 *
 * active_lock equals user_id while the request is pending or under review and
 * NULL otherwise. Its UNIQUE index lets the database itself refuse a second
 * active request, even when two uploads arrive at the same moment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('citizen_verification_requests', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('public_reference', 20)->nullable()->unique();

            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20);
            $table->unsignedBigInteger('active_lock')->nullable()->unique('cvr_active_lock_unique');

            $table->string('consent_version', 20);
            $table->timestamp('consented_at')->useCurrent();
            $table->timestamp('submitted_at')->useCurrent();

            $table->foreignId('review_started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('review_started_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();

            // Citizen-facing feedback and internal notes are kept apart.
            $table->string('rejection_reason', 40)->nullable();
            $table->string('citizen_feedback', 500)->nullable();
            $table->text('internal_note')->nullable();

            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->text('revocation_reason')->nullable();

            // Optimistic version check: a stale admin form cannot overwrite a newer decision.
            $table->unsignedInteger('version')->default(0);
            $table->timestamps();

            $table->index(['status', 'submitted_at'], 'cvr_status_submitted_idx');
            $table->index(['user_id', 'created_at'], 'cvr_user_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('citizen_verification_requests');
    }
};
