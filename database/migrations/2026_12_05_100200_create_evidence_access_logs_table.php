<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only chain-of-custody log: who uploaded, previewed, downloaded or
 * deleted which evidence item, and when. No file content, no IP addresses.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evidence_access_logs', function (Blueprint $table) {
            $table->id();

            $table->foreignId('evidence_item_id')
                ->constrained('evidence_items')
                ->cascadeOnDelete();

            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('action', 30);
            $table->string('channel', 10)->default('web');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['evidence_item_id', 'created_at'], 'eal_item_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evidence_access_logs');
    }
};
