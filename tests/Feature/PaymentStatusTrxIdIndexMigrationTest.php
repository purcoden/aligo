<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * Migration indeks (payment_status, trx_id) untuk query reconcilePaidUnfulfilled().
 * Skema dasar vip_transactions tidak ada di migration repo, jadi dibangun oleh
 * fixture (lihat BuildsPaymentFixtures).
 */
class PaymentStatusTrxIdIndexMigrationTest extends TestCase
{
    use BuildsPaymentFixtures;

    private const INDEX = 'vip_transactions_payment_status_trx_id_index';

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();
    }

    private function migration(): object
    {
        return require base_path('database/migrations/2026_09_25_000100_add_payment_status_trx_id_index_to_vip_transactions_table.php');
    }

    public function test_up_creates_the_named_index_on_payment_status_and_trx_id(): void
    {
        $this->assertFalse(Schema::hasIndex('vip_transactions', self::INDEX));

        $this->migration()->up();

        $this->assertTrue(Schema::hasIndex('vip_transactions', self::INDEX));

        $index = collect(Schema::getIndexes('vip_transactions'))->firstWhere('name', self::INDEX);
        $this->assertSame(['payment_status', 'trx_id'], $index['columns']);
        $this->assertFalse($index['unique']);
    }

    public function test_up_is_safe_to_run_twice_and_down_removes_only_this_index(): void
    {
        $migration = $this->migration();

        $migration->up();
        $migration->up(); // tidak error, tidak menggandakan

        $this->assertTrue(Schema::hasIndex('vip_transactions', 'vip_transactions_reference_unique'));

        $migration->down();
        $migration->down(); // idempoten

        $this->assertFalse(Schema::hasIndex('vip_transactions', self::INDEX));
        $this->assertTrue(Schema::hasIndex('vip_transactions', 'vip_transactions_reference_unique'), 'Indeks lain tidak tersentuh.');
    }

    public function test_the_reconcile_query_uses_the_new_index(): void
    {
        $this->migration()->up();

        // Bentuk query yang sama dengan Reconciler::reconcilePaidUnfulfilled().
        $plan = collect(DB::select(
            "EXPLAIN QUERY PLAN SELECT * FROM vip_transactions WHERE payment_status = 'paid' AND trx_id IS NULL AND status IN ('pending','unpaid') ORDER BY id LIMIT 50"
        ))->pluck('detail')->implode(' | ');

        $this->assertStringContainsString(self::INDEX, $plan);
        $this->assertStringContainsString('trx_id', $plan, 'Kedua kolom indeks dipakai untuk pencarian, bukan hanya payment_status.');
    }
}
