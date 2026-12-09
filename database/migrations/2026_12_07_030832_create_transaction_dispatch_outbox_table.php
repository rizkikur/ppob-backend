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
        Schema::create('transaction_dispatch_outbox', function (Blueprint $table) {
            $table->unsignedBigInteger('transaction_id')->primary();
            $table->string('queue');
            $table->timestamp('created_at');
            $table->timestamp('available_at');
            $table->uuid('claim_token')->nullable();
            $table->index(['available_at', 'transaction_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transaction_dispatch_outbox');
    }
};
