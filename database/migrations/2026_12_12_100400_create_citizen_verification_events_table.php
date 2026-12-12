<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only history of every verification request: submitted, cancelled,
 * review started, document viewed, approved, rejected, revoked, purged.
 * Administrative decisions are ALSO written to the shared admin_audit_events
 * table so they appear in the existing Audit Logs page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('citizen_verification_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('verification_request_id')
                ->constrained('citizen_verification_requests')
                ->cascadeOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type', 40);
            $table->string('previous_status', 20)->nullable();
            $table->string('new_status', 20)->nullable();
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['verification_request_id', 'created_at'], 'cve_request_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('citizen_verification_events');
    }
};
