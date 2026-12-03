
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offline_drafts', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->uuid('client_uuid');

            // Encrypted report details.
            $table->longText('payload');

            $table->unsignedInteger('client_version')
                ->default(1);

            $table->string('status', 20)
                ->default('synced');

            $table->timestamp('last_synced_at')->nullable();

            $table->timestamp('submitted_at')->nullable();

            $table->timestamps();

            $table->unique(['user_id', 'client_uuid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offline_drafts');
    }
};
