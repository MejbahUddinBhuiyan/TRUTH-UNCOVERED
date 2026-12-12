<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table): void {
            $table->string('moderation_visibility', 20)
                ->default('visible')
                ->after('status');
            $table->timestamp('moderation_hidden_at')
                ->nullable()
                ->after('moderation_visibility');
            $table->foreignId('moderation_hidden_by')
                ->nullable()
                ->after('moderation_hidden_at')
                ->constrained('users')
                ->nullOnDelete();

            $table->index(['moderation_visibility', 'status'], 'rep_mod_visibility_idx');
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table): void {
            $table->dropIndex('rep_mod_visibility_idx');
            $table->dropConstrainedForeignId('moderation_hidden_by');
            $table->dropColumn(['moderation_visibility', 'moderation_hidden_at']);
        });
    }
};
