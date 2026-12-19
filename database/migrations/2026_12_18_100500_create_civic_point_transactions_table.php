<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('civic_point_transactions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('contribution_type', 40);
            $table->string('contribution_reference', 80);
            // "{type}:{reference}" while transaction is an active award; NULL once reversed.
            $table->string('active_award_lock_key', 130)->nullable()->unique();
            $table->integer('points');
            $table->string('transaction_type', 24);
            $table->string('status', 24)->default('active');
            $table->foreignId('reversed_transaction_id')
                ->nullable()
                ->unique()
                ->constrained('civic_point_transactions')
                ->nullOnDelete();
            $table->string('award_reason', 255);
            $table->text('administrator_note')->nullable();
            $table->foreignId('administrator_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('created_at');

            $table->index(['user_id', 'status', 'created_at'], 'cpt_user_status_time_idx');
            $table->index(['contribution_type', 'contribution_reference'], 'cpt_contrib_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('civic_point_transactions');
    }
};
