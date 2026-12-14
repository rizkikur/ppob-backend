<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('topup_requests', function (Blueprint $table) {
            $table->timestamp('bank_received_at')->nullable();
            $table->string('bank_transfer_reference', 100)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('topup_requests', function (Blueprint $table) {
            $table->dropUnique(['bank_transfer_reference']);
            $table->dropColumn(['bank_received_at', 'bank_transfer_reference']);
        });
    }
};
