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
        Schema::create('supplier_api_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('transaction_id')->nullable()->index();
            $table->string('provider_slug', 50)->index();
            $table->string('direction', 25)->index(); // OUTBOUND, INCOMING_CALLBACK
            $table->string('tracer_id', 100)->nullable()->index();
            $table->string('action', 100)->nullable();
            $table->string('endpoint', 500)->nullable();
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->smallInteger('http_status')->nullable();
            $table->integer('duration_ms')->nullable();
            $table->timestamp('created_at')->nullable()->index();

            $table->index(['transaction_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('supplier_api_logs');
    }
};

