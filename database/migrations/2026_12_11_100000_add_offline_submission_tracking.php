<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offline_drafts', function (Blueprint $table): void {
            $table->foreignId('report_id')->nullable()->unique()->constrained('reports')->nullOnDelete();
            $table->longText('sync_manifest')->nullable();
            $table->longText('submission_receipt')->nullable();
            $table->char('report_fingerprint', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('offline_drafts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('report_id');
            $table->dropColumn(['sync_manifest', 'submission_receipt', 'report_fingerprint']);
        });
    }
};
