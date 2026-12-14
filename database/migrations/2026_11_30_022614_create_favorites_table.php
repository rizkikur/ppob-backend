<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('service', 32);
            $table->string('label', 80)->nullable();
            $table->string('customer_number', 64);
            $table->string('provider_code', 64)->default('');
            $table->timestamps();

            $table->unique(
                ['user_id', 'service', 'provider_code', 'customer_number'],
                'favorites_identity_unique'
            );
            $table->index(
                ['user_id', 'service', 'created_at'],
                'favorites_user_service_created_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('favorites');
    }
};
