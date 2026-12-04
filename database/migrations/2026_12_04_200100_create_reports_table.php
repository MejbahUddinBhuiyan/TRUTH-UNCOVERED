<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('reference', 40)->nullable()->unique();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->foreignId('institution_id')
                ->nullable()
                ->constrained('institutions')
                ->nullOnDelete();

            $table->string('institution_name', 160)->nullable();

            $table->string('title', 200)->nullable();
            $table->string('category', 60)->nullable();
            $table->text('description')->nullable();

            $table->date('incident_date')->nullable();
            $table->string('incident_time', 10)->nullable();

            $table->string('division', 80)->nullable();
            $table->string('district', 100)->nullable();
            $table->string('upazila_or_location', 255)->nullable();

            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();

            $table->string('identity_preference', 30)->default('anonymous');
            $table->string('status', 30)->default('draft');

            $table->uuid('client_draft_uuid')->nullable()->unique();

            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'status'], 'rep_user_status_idx');
            $table->index(['category', 'division'], 'rep_cat_div_idx');
            $table->index(['status', 'submitted_at'], 'rep_status_submitted_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
    }
};
