<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('topup_requests', function (Blueprint $table) {
            $table->smallInteger('unique_code')->nullable()->after('amount_cents');
            $table->bigInteger('total_transfer_cents')->nullable()->after('unique_code');
            $table->timestamp('expires_at')->nullable()->after('confirmed_at')->index();
            $table->string('proof_path', 255)->nullable()->after('expires_at');
            $table->timestamp('proof_uploaded_at')->nullable()->after('proof_path');
            $table->bigInteger('verified_amount_cents')->nullable()->after('proof_uploaded_at');
            $table->bigInteger('unique_code_revenue_cents')->nullable()->after('verified_amount_cents');
        });

        DB::statement(
            "CREATE UNIQUE INDEX topup_manual_pending_total_transfer_unique ON topup_requests (total_transfer_cents) WHERE status = 'pending' AND method = 'manual_transfer' AND total_transfer_cents IS NOT NULL"
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS topup_manual_pending_total_transfer_unique');

        Schema::table('topup_requests', function (Blueprint $table) {
            $table->dropColumn([
                'unique_code',
                'total_transfer_cents',
                'expires_at',
                'proof_path',
                'proof_uploaded_at',
                'verified_amount_cents',
                'unique_code_revenue_cents',
            ]);
        });
    }
};
