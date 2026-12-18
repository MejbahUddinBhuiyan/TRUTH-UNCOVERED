<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publication_reviews', function (Blueprint $table): void {
            // Private, explicitly authorized BDT snapshot; existing reviews get no grant.
            $table->decimal('aggregate_bribe_amount', 12, 2)->nullable();
            $table->text('monetary_authorization_basis')->nullable();
            $table->foreignId('monetary_authorized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('monetary_authorized_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('publication_reviews', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('monetary_authorized_by');
            $table->dropColumn(['aggregate_bribe_amount', 'monetary_authorization_basis', 'monetary_authorized_at']);
        });
    }
};
