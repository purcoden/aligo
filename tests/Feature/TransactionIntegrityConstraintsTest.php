<?php

namespace Tests\Feature;

use App\Models\VipTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Integritas DB transaksi: unique payment_reference & (provider, trx_id),
 * serta bukti bahwa retry pembayaran dan migrasi tetap aman.
 * Hanya memakai SQLite :memory: — tidak menyentuh provider eksternal.
 */
class TransactionIntegrityConstraintsTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2026_12_05_000200_add_unique_payment_reference_and_provider_trx_id_to_vip_transactions.php';

    private int $seq = 0;

    private function trx(array $over = []): VipTransaction
    {
        $n = ++$this->seq;

        return VipTransaction::create($over + [
            'reference'         => 'ALG-IT-' . $n,
            'kind'              => 'game',
            'provider'          => 'digiflazz',
            'channel'           => VipTransaction::CHANNEL_WEB,
            'service_code'      => 'SKU' . $n,
            'service_name'      => 'Produk ' . $n,
            'target'            => '12345',
            'quantity'          => 1,
            'cost_price'        => 9000,
            'sell_price'        => 10000,
            'payment_amount'    => 10000,
            'payment_gateway'   => VipTransaction::GATEWAY_DUITKU,
            'payment_reference' => 'ALG-IT-' . $n . '-1',
            'payment_status'    => VipTransaction::PAY_UNPAID,
            'status'            => VipTransaction::STATUS_UNPAID,
            'meta'              => ['duitku_reference' => 'D-' . $n],
        ]);
    }

    private function migration(): object
    {
        return require base_path(self::MIGRATION);
    }

    // ---------------------------------------------------------------- constraint

    public function test_duplicate_payment_reference_is_rejected_but_nulls_are_allowed(): void
    {
        $a = $this->trx();

        try {
            $this->trx(['payment_reference' => $a->payment_reference]);
            $this->fail('payment_reference duplikat seharusnya ditolak DB.');
        } catch (UniqueConstraintViolationException) {
            $this->assertSame(1, VipTransaction::where('payment_reference', $a->payment_reference)->count());
        }

        // Draft belum bertagihan: payment_reference NULL boleh banyak.
        $this->trx(['payment_reference' => null]);
        $this->trx(['payment_reference' => null]);
        $this->assertSame(2, VipTransaction::whereNull('payment_reference')->count());
    }

    public function test_duplicate_provider_trx_id_is_rejected_per_provider_only(): void
    {
        $this->trx(['provider' => 'digiflazz', 'trx_id' => 'FVR-DUP-1']);

        try {
            $this->trx(['provider' => 'digiflazz', 'trx_id' => 'FVR-DUP-1']);
            $this->fail('(provider, trx_id) duplikat seharusnya ditolak DB.');
        } catch (UniqueConstraintViolationException) {
            $this->assertSame(1, VipTransaction::where('trx_id', 'FVR-DUP-1')->count());
        }

        // Provider berbeda dengan ID yang kebetulan sama: sah.
        $this->trx(['provider' => 'vipayment', 'trx_id' => 'FVR-DUP-1']);
        // Belum diteruskan ke provider: trx_id NULL boleh banyak.
        $this->trx(['trx_id' => null]);
        $this->trx(['trx_id' => null]);

        $this->assertSame(2, VipTransaction::where('trx_id', 'FVR-DUP-1')->count());
    }

    public function test_legitimate_payment_retry_changes_attempt_on_same_row(): void
    {
        $t = $this->trx(['payment_reference' => 'ALG-RETRY-1', 'payment_attempt' => 1]);

        // charge() berikutnya pada transaksi yang sama: merchant_ref baru, baris sama.
        $t->update(['payment_reference' => 'ALG-RETRY-2', 'payment_attempt' => 2]);
        // Menulis ulang nilai yang sama (update ulang/recover) juga aman.
        $t->update(['payment_reference' => 'ALG-RETRY-2']);

        $this->assertSame('ALG-RETRY-2', $t->fresh()->payment_reference);
    }

    // ---------------------------------------------------------------- migration

    public function test_migration_installs_unique_indexes_and_rolls_back_without_touching_data(): void
    {
        $t = $this->trx(['trx_id' => 'KEEP-1']);

        $this->assertTrue(Schema::hasIndex('vip_transactions', 'uq_vip_trx_payment_reference'));
        $this->assertTrue(Schema::hasIndex('vip_transactions', 'uq_vip_trx_provider_trx_id'));

        $m = $this->migration();
        $m->down();

        $this->assertFalse(Schema::hasIndex('vip_transactions', 'uq_vip_trx_payment_reference'));
        $this->assertFalse(Schema::hasIndex('vip_transactions', 'uq_vip_trx_provider_trx_id'));
        $this->assertSame('KEEP-1', $t->fresh()->trx_id);

        $m->up();
        $m->up();   // idempoten bila diulang

        $this->assertTrue(Schema::hasIndex('vip_transactions', 'uq_vip_trx_payment_reference'));
        $this->assertSame(1, VipTransaction::count());
    }

    public function test_migration_does_not_fail_on_existing_duplicates_and_leaves_rows_untouched(): void
    {
        $this->migration()->down();

        $a = $this->trx(['payment_reference' => 'DUP-REF', 'trx_id' => 'DUP-TRX']);
        $b = $this->trx(['payment_reference' => 'DUP-REF', 'trx_id' => 'DUP-TRX']);

        $this->migration()->up();   // tidak boleh melempar

        $this->assertFalse(Schema::hasIndex('vip_transactions', 'uq_vip_trx_payment_reference'));
        $this->assertTrue(Schema::hasIndex('vip_transactions', 'idx_vip_trx_payment_reference'));
        $this->assertTrue(Schema::hasIndex('vip_transactions', 'idx_vip_trx_provider_trx_id'));
        $this->assertSame(2, VipTransaction::where('payment_reference', 'DUP-REF')->count());

        $this->migration()->down();
        $this->assertFalse(Schema::hasIndex('vip_transactions', 'idx_vip_trx_payment_reference'));
        $this->assertSame(2, DB::table('vip_transactions')->count());
    }
}
