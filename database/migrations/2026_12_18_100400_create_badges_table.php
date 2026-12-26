<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('badges', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name_en', 120);
            $table->string('name_bn', 160);
            $table->string('description_en', 400);
            $table->string('description_bn', 500);
            $table->string('requirement_type', 40);
            $table->unsignedInteger('threshold');
            $table->string('icon_key', 40);
            $table->string('color_token', 30);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['is_active', 'sort_order'], 'badges_active_sort_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('badges');
    }
};
