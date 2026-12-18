<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Delivery records for transactional email. Stores no message body, no
 * API key and no raw provider error text.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_notifications', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('dedupe_key', 190)->unique();
            $table->string('event', 60)->index();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('report_id')->nullable()->constrained('reports')->nullOnDelete();
            $table->string('locale', 5)->default('en');
            $table->string('status', 20)->default('pending')->index();
            $table->string('skip_reason', 40)->nullable();
            $table->string('provider', 20)->default('brevo');
            $table->string('provider_message_id', 190)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('last_http_status')->nullable();
            $table->string('last_error_code', 60)->nullable();
            // Non-sensitive render context only (e.g. status value, organization uuid).
            $table->json('context')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_notifications');
    }
};
