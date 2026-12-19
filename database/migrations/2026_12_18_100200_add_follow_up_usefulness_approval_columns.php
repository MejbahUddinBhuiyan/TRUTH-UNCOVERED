<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('report_follow_ups', function (Blueprint $table): void {
            $table->string('approval_status', 20)
                ->default('pending')
                ->after('submitted_at');

            $table->timestamp('useful_approved_at')
                ->nullable()
                ->after('approval_status');

            $table->foreignId('useful_approved_by')
                ->nullable()
                ->after('useful_approved_at')
                ->constrained('users')
                ->nullOnDelete();

            $table->text('approval_reason')
                ->nullable()
                ->after('useful_approved_by');

            $table->index(['approval_status', 'submitted_at'], 'follow_up_approval_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('report_follow_ups', function (Blueprint $table): void {
            $table->dropIndex('follow_up_approval_status_idx');
            $table->dropConstrainedForeignId('useful_approved_by');
            $table->dropColumn(['approval_status', 'useful_approved_at', 'approval_reason']);
        });
    }
};
