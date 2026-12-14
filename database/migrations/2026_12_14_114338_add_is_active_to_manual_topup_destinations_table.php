<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('manual_topup_destinations', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('account_name');
        });

        $firstDestination = DB::table('manual_topup_destinations')->orderBy('id')->value('id');
        if ($firstDestination !== null) {
            DB::table('manual_topup_destinations')->where('id', '!=', $firstDestination)->update(['is_active' => false]);
            DB::table('manual_topup_destinations')->where('id', $firstDestination)->update(['is_active' => true]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('manual_topup_destinations', function (Blueprint $table) {
            $table->dropColumn('is_active');
        });
    }
};
