<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('article_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name_en', 120);
            $table->string('name_bn', 120);
            $table->text('description_en')->nullable();
            $table->text('description_bn')->nullable();
            $table->timestamps();
        });

        Schema::create('topics', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->string('name_en', 160);
            $table->string('name_bn', 160);
            $table->text('description_en')->nullable();
            $table->text('description_bn')->nullable();
            $table->timestamps();
        });

        Schema::create('articles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('article_category_id')->constrained('article_categories')->restrictOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('slug', 190)->unique();
            $table->string('status', 20)->default('draft')->index();
            $table->string('title_en', 200);
            $table->string('title_bn', 200)->nullable();
            $table->text('excerpt_en')->nullable();
            $table->text('excerpt_bn')->nullable();
            $table->longText('body_en');
            $table->longText('body_bn')->nullable();
            $table->json('sources_en')->nullable();
            $table->json('sources_bn')->nullable();
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamps();

            $table->index(['status', 'published_at']);
        });

        Schema::create('article_topic', function (Blueprint $table): void {
            $table->foreignId('article_id')->constrained('articles')->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained('topics')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['article_id', 'topic_id']);
        });

        Schema::create('topic_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained('topics')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'topic_id']);
        });

        Schema::create('contributor_approvals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at');
            $table->timestamp('revoked_at')->nullable();
            $table->text('approval_reason')->nullable();
            $table->text('revocation_reason')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'revoked_at']);
        });

        Schema::create('article_notification_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('article_id')->constrained('articles')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->uuid('notification_id')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['article_id', 'user_id']);
        });

        $now = now();
        DB::table('article_categories')->insert([
            [
                'slug' => 'legal-rights',
                'name_en' => 'Legal Rights',
                'name_bn' => 'আইনি অধিকার',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'slug' => 'reporting-steps',
                'name_en' => 'Reporting Steps',
                'name_bn' => 'প্রতিবেদনের ধাপ',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'slug' => 'safety-tips',
                'name_en' => 'Safety Tips',
                'name_bn' => 'নিরাপত্তা পরামর্শ',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('article_notification_deliveries');
        Schema::dropIfExists('contributor_approvals');
        Schema::dropIfExists('topic_subscriptions');
        Schema::dropIfExists('article_topic');
        Schema::dropIfExists('articles');
        Schema::dropIfExists('topics');
        Schema::dropIfExists('article_categories');
    }
};
