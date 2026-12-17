<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_follow_ups', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('content');
            $table->uuid('idempotency_key');
            $table->timestamp('submitted_at');

            $table->unique(['report_id', 'user_id', 'idempotency_key'], 'follow_up_owner_retry_unique');
            $table->index(['report_id', 'submitted_at', 'id'], 'follow_up_report_timeline_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_follow_ups');
    }
};
