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
        Schema::table('partners', function (Blueprint $table) {
            $table->text('secret')->change();
            $table->text('callback_secret')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('partners')->whereRaw('length(secret) > 255 or length(callback_secret) > 255')->exists()) {
            throw new RuntimeException('Cannot narrow encrypted partner secrets without losing data.');
        }

        Schema::table('partners', function (Blueprint $table) {
            $table->string('secret', 255)->change();
            $table->string('callback_secret', 255)->nullable()->change();
        });
    }
};
