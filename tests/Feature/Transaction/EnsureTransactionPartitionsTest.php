<?php

namespace Tests\Feature\Transaction;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EnsureTransactionPartitionsTest extends TestCase
{
    public function test_command_skips_non_postgresql_databases(): void
    {
        config(['database.default' => 'sqlite']);

        $this->artisan('ppob:partitions:ensure')
            ->expectsOutput('Pembuatan partisi transaksi hanya berlaku untuk PostgreSQL.')
            ->assertSuccessful();
    }

    public function test_command_prepares_partitions_idempotently_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Requires a PostgreSQL connection.');
        }

        DB::beginTransaction();

        try {
            $schema = 'partition_test_'.bin2hex(random_bytes(8));
            DB::statement("CREATE SCHEMA {$schema}");
            DB::statement("SET LOCAL search_path TO {$schema}");
            DB::statement('CREATE TABLE transactions (created_at timestamptz NOT NULL) PARTITION BY RANGE (created_at)');

            $this->artisan('ppob:partitions:ensure')->assertSuccessful();
            $this->artisan('ppob:partitions:ensure')->assertSuccessful();

            $month = CarbonImmutable::parse(DB::scalar('SELECT CURRENT_DATE'))->startOfMonth();
            for ($offset = 0; $offset <= 3; $offset++) {
                $start = $month->addMonths($offset);
                $partition = DB::scalar(
                    'INSERT INTO transactions (created_at) VALUES (?) RETURNING tableoid::regclass::text',
                    [$start->toDateString()],
                );
                $this->assertSame('transactions_'.$start->format('Y_m'), $partition);
            }
        } finally {
            DB::rollBack();
        }
    }
}
