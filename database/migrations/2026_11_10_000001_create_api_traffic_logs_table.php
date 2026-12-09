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
        Schema::create('api_traffic_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_id')->index();
            $table->string('client_type', 30)->index();
            $table->string('client_id', 100)->nullable()->index();
            $table->string('client_name', 150)->nullable();
            $table->string('ip_address', 45)->index();
            $table->string('user_agent', 255)->nullable();
            $table->string('method', 10)->index();
            $table->string('endpoint', 255)->index();
            $table->string('route_name', 100)->nullable();
            $table->smallInteger('http_status')->index();
            $table->integer('response_time_ms');
            $table->json('request_headers')->nullable();
            $table->json('request_body')->nullable();
            $table->json('response_headers')->nullable();
            $table->json('response_body')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            // Composite indexes for fast analytical & filtering queries
            $table->index(['http_status', 'created_at']);
            $table->index(['client_type', 'created_at']);
            $table->index(['endpoint', 'created_at']);
            $table->index(['method', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('api_traffic_logs');
    }
};

