<?php

use App\Domain\Shared\Services\ReferenceGenerator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            Schema::table('transactions', function (Blueprint $table) {
                $table->string('reference_no', 32)->nullable()->after('id');
                $table->index('reference_no', 'idx_transactions_reference_no');
            });
        } else {
            // PostgreSQL partitioned table or MySQL
            DB::statement('ALTER TABLE transactions ADD COLUMN IF NOT EXISTS reference_no VARCHAR(32)');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_transactions_reference_no ON transactions (reference_no)');
        }

        // Backfill existing transactions if any
        $transactions = DB::table('transactions')->whereNull('reference_no')->get(['id', 'created_at']);
        foreach ($transactions as $trx) {
            $date = $trx->created_at ? new \DateTime($trx->created_at) : null;
            $ref = ReferenceGenerator::generateTransactionReference($date);
            DB::table('transactions')->where('id', $trx->id)->update(['reference_no' => $ref]);
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            Schema::table('transactions', function (Blueprint $table) {
                $table->dropIndex('idx_transactions_reference_no');
                $table->dropColumn('reference_no');
            });
        } else {
            DB::statement('DROP INDEX IF EXISTS idx_transactions_reference_no');
            DB::statement('ALTER TABLE transactions DROP COLUMN IF EXISTS reference_no');
        }
    }
};

