<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('promo_id')->nullable()->after('partner_id')->index();
            $table->string('promo_code', 40)->nullable()->after('promo_id');
            $table->bigInteger('discount_cents')->default(0)->after('promo_code');
            $table->bigInteger('cashback_cents')->default(0)->after('discount_cents');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex(['promo_id']);
            $table->dropColumn(['promo_id', 'promo_code', 'discount_cents', 'cashback_cents']);
        });
    }
};
