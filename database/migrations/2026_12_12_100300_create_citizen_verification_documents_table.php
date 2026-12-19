<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Metadata of the encrypted NID image. The image itself is ciphertext under
 * storage/app/private/identity-verification/, never in MySQL, never public.
 * No NID number is stored anywhere.
 *
 * deleted_at marks that the ciphertext was erased by the retention policy;
 * the row stays so the decision history still shows a document existed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('citizen_verification_documents', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('verification_request_id')
                ->constrained('citizen_verification_requests')
                ->cascadeOnDelete();

            $table->string('storage_key', 64)->unique();
            $table->text('wrapped_key');
            $table->string('key_id', 20);
            $table->unsignedTinyInteger('encryption_version')->default(1);

            $table->string('mime_type', 40);
            $table->unsignedInteger('file_size');
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->char('sha256', 64);

            $table->timestamp('uploaded_at')->useCurrent();
            $table->timestamp('retention_until')->nullable();
            $table->boolean('retention_hold')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['retention_until', 'retention_hold'], 'cvd_retention_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('citizen_verification_documents');
    }
};
