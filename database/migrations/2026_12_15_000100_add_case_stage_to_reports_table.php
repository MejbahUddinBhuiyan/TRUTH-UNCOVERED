<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Preserve historical reports and events. Existing stages are inferred
        // read-only until the next real authorized transition.
        Schema::table('reports', function (Blueprint $table): void {
            $table->string('case_stage', 32)->nullable();
            $table->unsignedInteger('case_stage_version')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table): void {
            $table->dropColumn(['case_stage', 'case_stage_version']);
        });
    }
};
