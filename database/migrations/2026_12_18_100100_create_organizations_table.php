<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Responsible organizations that administrators can assign verified cases to.
 * Deliberately separate from `institutions` (the institution a citizen reported).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name', 160);
            $table->string('name_bn', 160)->nullable();
            $table->string('type', 40)->default('government');
            $table->string('division', 100)->nullable();
            $table->string('district', 100)->nullable();
            $table->string('description', 1000)->nullable();
            // Private administrative contact. Never shown publicly or emailed to citizens.
            $table->string('contact_email', 190)->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->unique('name');
            $table->index(['division', 'district']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizations');
    }
};
