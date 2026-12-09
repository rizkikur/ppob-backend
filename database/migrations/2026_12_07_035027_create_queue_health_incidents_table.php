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
        Schema::create('queue_health_incidents', function (Blueprint $table) {
            $table->id();
            $table->string('connection');
            $table->string('queue');
            $table->string('kind');
            $table->string('open_key', 64)->nullable()->unique();
            $table->timestamp('detected_at');
            $table->timestamp('resolved_at')->nullable();
            $table->unsignedInteger('pending')->nullable();
            $table->unsignedInteger('reserved')->nullable();
            $table->unsignedInteger('pool_reserved')->nullable();
            $table->unsignedInteger('oldest_seconds')->nullable();
            $table->unsignedInteger('outbox')->nullable();
            $table->unsignedInteger('outbox_seconds')->nullable();
            $table->index(['connection', 'resolved_at']);
            $table->index('resolved_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('queue_health_incidents');
    }
};
