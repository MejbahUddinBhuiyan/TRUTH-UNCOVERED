<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publication_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('report_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('title', 200)->nullable();
            $table->text('summary')->nullable();
            $table->string('category', 60)->nullable();
            $table->string('division', 80)->nullable();
            $table->string('district', 100)->nullable();
            $table->string('institution_name', 160)->nullable();
            $table->date('incident_date')->nullable();
            $table->boolean('publication_requested')->default(false);
            $table->text('authorization_basis')->nullable();
            $table->foreignId('authorized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('authorized_at')->nullable();
            $table->boolean('privacy_cleared')->default(false);
            $table->foreignId('privacy_cleared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('privacy_cleared_at')->nullable();
            $table->string('approval_status', 20)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedInteger('version')->default(0);
            $table->timestamps();
            $table->index(['approval_status', 'revoked_at'], 'pr_approval_revoked_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publication_reviews');
    }
};
