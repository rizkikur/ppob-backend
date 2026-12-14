<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('transaction_dispatch_outbox', function (Blueprint $table) {
            $table->timestamp('published_at')->nullable()->index();
            $table->unsignedInteger('publish_count')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transaction_dispatch_outbox', function (Blueprint $table) {
            $table->dropIndex(['published_at']);
            $table->dropColumn(['published_at', 'publish_count']);
        });
    }
};
