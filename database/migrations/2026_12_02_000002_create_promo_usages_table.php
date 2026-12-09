<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promo_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promo_id')->constrained('promos')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('transaction_id')->unique();
            $table->string('promo_type', 20); // discount, cashback
            $table->bigInteger('benefit_cents');
            $table->string('status', 20)->default('reserved'); // reserved, applied, released
            $table->timestamp('cashback_credited_at')->nullable();
            $table->timestamps();

            $table->index(['promo_id', 'user_id', 'status']);
            $table->index(['promo_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promo_usages');
    }
};
