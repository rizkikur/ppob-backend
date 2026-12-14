<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transaction_export_jobs', function (Blueprint $table) {
            $table->string('export_type', 40)->default('transactions')->after('admin_id');
            $table->index(['admin_id', 'export_type', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('transaction_export_jobs', function (Blueprint $table) {
            $table->dropIndex(['admin_id', 'export_type', 'id']);
            $table->dropColumn('export_type');
        });
    }
};
