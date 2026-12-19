<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Encrypted Evidence Vault (Member-2).
 *
 * This table holds ONLY safe metadata. File bytes never enter MySQL: the
 * ciphertext lives under storage/app/private/vault/, addressed by an opaque
 * random storage_key. Each file's data key is stored wrapped (encrypted) by
 * the master key from .env, so a database dump alone cannot decrypt anything.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evidence_items', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();

            $table->foreignId('report_id')
                ->constrained('reports')
                ->cascadeOnDelete();

            $table->foreignId('uploaded_by')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->foreignId('deleted_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            // Display-only metadata (sanitized, always escaped on output).
            $table->string('original_name', 160);
            $table->string('description', 500)->nullable();
            $table->string('kind', 20);
            $table->string('mime_type', 100);
            $table->string('extension', 10);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);

            // Encrypted original.
            $table->string('storage_key', 64)->unique();
            $table->text('wrapped_key');
            $table->string('key_id', 20);
            $table->unsignedTinyInteger('encryption_version')->default(1);

            // Encrypted watermarked view copy (images only).
            $table->string('watermark_storage_key', 64)->nullable()->unique();
            $table->text('watermark_wrapped_key')->nullable();
            $table->unsignedBigInteger('watermark_size_bytes')->nullable();

            // Replay protection: the same client request cannot create two rows.
            $table->uuid('idempotency_key')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['uploaded_by', 'idempotency_key'], 'evi_uploader_idem_unique');
            $table->index(['report_id', 'created_at'], 'evi_report_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evidence_items');
    }
};
