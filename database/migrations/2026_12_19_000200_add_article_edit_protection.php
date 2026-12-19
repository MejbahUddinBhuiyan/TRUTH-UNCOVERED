<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->unsignedInteger('version')->default(1);
            $table->uuid('submission_key')->nullable();
            $table->unique(['author_id', 'submission_key'], 'articles_author_submission_key_unique');
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->dropUnique('articles_author_submission_key_unique');
            $table->dropColumn(['version', 'submission_key']);
        });
    }
};
