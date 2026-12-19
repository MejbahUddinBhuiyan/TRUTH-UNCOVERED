<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('report_status_histories', function (Blueprint $table): void {
            $table->text('note')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Refuse a rollback that would truncate already recorded explanations.
        if (DB::table('report_status_histories')->whereRaw('LENGTH(note) > 500')->exists()) {
            throw new RuntimeException('Cannot narrow history notes while explanations exceed 500 bytes.');
        }

        Schema::table('report_status_histories', function (Blueprint $table): void {
            $table->string('note', 500)->nullable()->change();
        });
    }
};
