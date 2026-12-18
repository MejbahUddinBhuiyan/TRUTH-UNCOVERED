<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('impact_stories', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('slug', 190)->unique();
            $table->foreignId('report_id')->constrained('reports')->cascadeOnDelete();
            $table->foreignId('case_outcome_id')->constrained('case_outcomes')->restrictOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 30)->default('draft')->index();
            // Equals report_id unless the story is archived or rejected:
            // at most one active story per case.
            $table->unsignedBigInteger('active_lock')->nullable()->unique();

            $table->string('category', 60);
            $table->string('location_en', 120)->nullable();
            $table->string('location_bn', 120)->nullable();
            $table->date('outcome_date')->nullable();

            foreach (['en', 'bn'] as $locale) {
                $table->string('title_'.$locale, 160)->nullable();
                $table->string('summary_'.$locale, 400)->nullable();
                $table->text('challenge_'.$locale)->nullable();
                $table->text('action_'.$locale)->nullable();
                $table->text('outcome_'.$locale)->nullable();
                $table->text('impact_'.$locale)->nullable();
            }

            $table->json('privacy_checklist')->nullable();
            $table->char('content_hash', 64)->nullable();
            $table->char('approved_hash', 64)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'published_at']);
            $table->index('category');
        });

        Schema::create('impact_story_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('impact_story_id')->constrained('impact_stories')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 30);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->text('comment')->nullable();
            $table->char('content_hash', 64)->nullable();
            $table->unsignedInteger('story_version');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('impact_story_reviews');
        Schema::dropIfExists('impact_stories');
    }
};
