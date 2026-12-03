<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_case_summaries', function (Blueprint $table) {
            $table->id();

            $table->string('reference', 40)->unique();

            $table->string('title', 200);
            $table->text('summary');

            $table->string('category', 60);
            $table->string('division', 80);
            $table->string('district', 100)->nullable();

            $table->string('institution_name', 160)->nullable();
            $table->date('incident_date')->nullable();

            $table->string('approval_status', 20)
                ->default('pending');

            $table->string('visibility', 20)
                ->default('hidden');

            $table->timestamp('published_at')->nullable();

            $table->timestamps();

            $table->index(
                ['approval_status', 'visibility', 'published_at'],
                'pcs_public_lookup_idx'
            );

            $table->index(
                ['category', 'division'],
                'pcs_category_division_idx'
            );

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_case_summaries');
    }
};
