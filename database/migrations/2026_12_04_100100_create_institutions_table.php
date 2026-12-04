<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institutions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();

            $table->string('name', 160);
            $table->string('category', 40);
            $table->string('division', 40);
            $table->string('district', 60);
            $table->text('description')->nullable();

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->index(
                ['category', 'division', 'district'],
                'inst_cat_div_dist_idx'
            );
            $table->index('name', 'inst_name_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institutions');
    }
};
