<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\ServiceCategory;
use App\Models\TransactionRefund;
use App\Models\User;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Payment\TransactionRefundService;
use App\Support\CustomerOrderStatus;
use App\Support\CustomerOrderSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OwnerReplacementReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        $roleId = DB::table('roles')->insertGetId([
            'name' => 'Administrator', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $modId = DB::table('modules')->where('slug', 'transactions')->value('id')
            ?: DB::table('modules')->insertGetId(['name' => 'Transaksi', 'slug' => 'transactions', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('role_permissions')->insert([
            'role_id' => $roleId, 'module_id' => $modId, 'can_view' => 1, 'can_create' => 1, 'can_edit' => 1, 'can_delete' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::create([
            'name' => 'Owner ALIGO', 'email' => 'owner-rep@aligo.test', 'password' => bcrypt('Secret123!'), 'role_id' => $roleId,
        ]);
    }

    private function createService(): VipService
    {
        $cat = ServiceCategory::firstOrCreate(
            ['kind' => 'game', 'name' => 'MOBILE LEGENDS'],
            ['label' => 'Mobile Legends', 'sort_order' => 1, 'is_active' => true]
        );

        return VipService::create([
            'kind' => 'game', 'provider' => VipService::PROVIDER_DIGIFLAZZ, 'service_category_id' => $cat->id,
            'code' => 'pre34881533', 'category' => 'MOBILE LEGENDS', 'name' => 'Mobile Legends Weekly Diamond Pass (Indonesia)',
            'price_basic' => 30937, 'price_premium' => 30937, 'price_special' => 30937,
            'margin_type' => 'flat', 'margin_value' => 963, 'status' => 'available', 'is_active' => true,
        ]);
    }

    public function test_completed_owner_replacement_reconciles_customer_status_cancels_pending_refund_and_locks_retry_and_refund(): void
    {
        $admin = $this->createAdmin();
        $svc = $this->createService();
        $customer = Customer::create([
            'name' => 'Joko', 'username' => 'joko_test', 'email' => 'joko@aligo.test', 'phone' => '081234567890', 'password' => bcrypt('Secret123!'),
        ]);

        // Order pelanggan asal (#56): paid Rp29.200, attempt lama gagal di KADAIUDA, refund_status pending
        $orig = VipTransaction::create([
            'reference' => 'ALG261231ORIG56', 'trx_id' => 'FVR-ALG261231ORIG56-R8', 'provider' => 'digiflazz',
            'provider_ref_id' => 'FVR-ALG261231ORIG56-R8', 'provider_rc' => '02', 'provider_message' => 'Transaksi Gagal',
            'kind' => 'game', 'vip_service_id' => $svc->id, 'service_code' => $svc->code, 'service_name' => $svc->name,
            'target' => '2320354267', 'zone' => '9527', 'quantity' => 1,
            'cost_price' => 28343, 'sell_price' => 29200, 'margin_snapshot' => 857, 'payment_amount' => 29406,
            'status' => VipTransaction::STATUS_ERROR, 'payment_status' => VipTransaction::PAY_PAID, 'refund_status' => VipTransaction::REFUND_PENDING,
            'channel' => VipTransaction::CHANNEL_WEB, 'customer_id' => $customer->id, 'customer_name' => $customer->name, 'customer_email' => $customer->email,
            'meta' => [
                'previous_provider_attempts' => [
                    ['attempt' => 1, 'provider_ref_id' => 'FVR-ALG261231ORIG56', 'status' => 'error', 'provider_rc' => '02', 'provider_message' => 'Transaksi Gagal'],
                ],
                'provider_dispatch' => ['state' => VipTransaction::DISPATCH_ACCEPTED, 'rc' => '02'],
            ],
        ]);

        $pendingRefund = TransactionRefund::create([
            'vip_transaction_id' => $orig->id, 'idempotency_key' => "refund:{$orig->id}:v1",
            'mode' => TransactionRefund::MODE_MANUAL, 'status' => TransactionRefund::STATUS_PENDING,
            'amount' => 29406, 'reason' => 'Gagal KADAIUDA', 'actor_name' => 'Sistem Deteksi Otomatis',
        ]);

        // Order pengganti internal (#57): tetap simpan customer_id asli, status success, SN valid, biaya internal Rp1.737
        $rep = VipTransaction::create([
            'reference' => 'ALG261231REP57', 'trx_id' => 'FVR-ALG261231REP57', 'provider' => 'digiflazz',
            'provider_ref_id' => 'FVR-ALG261231REP57', 'provider_rc' => '00', 'provider_message' => 'Transaksi Sukses',
            'provider_sn' => '23203542679527 . RefId: LAND2612315VIIBZTMFU',
            'kind' => 'game', 'vip_service_id' => $svc->id, 'service_code' => $svc->code, 'service_name' => $svc->name,
            'target' => '2320354267', 'zone' => '9527', 'quantity' => 1,
            'cost_price' => 30937, 'sell_price' => 0, 'margin_snapshot' => -30937, 'payment_amount' => 0,
            'status' => VipTransaction::STATUS_SUCCESS, 'payment_status' => VipTransaction::PAY_MANUAL, 'refund_status' => VipTransaction::REFUND_NONE,
            'channel' => VipTransaction::CHANNEL_ADMIN, 'customer_id' => $customer->id, 'customer_name' => $customer->name, 'customer_email' => $customer->email,
            'meta' => [
                'owner_replacement' => [
                    'replaces_order_id' => $orig->id, 'replaces_order_reference' => $orig->reference,
                    'seller_name' => 'Gameland', 'original_customer_sell_idr' => 29200,
                    'replacement_modal_idr' => 30937, 'owner_net_subsidy_vs_sell' => 1737,
                ],
            ],
        ]);

        // Tautkan hasil final replacement ke order asal & batalkan antrean refund (audit-safe: status = canceled, tidak dihapus)
        $meta = (array) $orig->meta;
        $meta['replacement_order'] = [
            'id' => $rep->id, 'reference' => $rep->reference, 'provider_ref_id' => $rep->provider_ref_id,
            'seller_name' => 'Gameland', 'status' => 'success', 'provider_rc' => '00',
            'provider_sn' => $rep->provider_sn, 'replacement_cost' => 30937, 'owner_operational_cost_idr' => 1737,
            'completed_at' => now()->toIso8601String(),
        ];
        $orig->meta = $meta;
        $orig->save();

        $canceled = app(TransactionRefundService::class)->cancelPendingRefundForReplacement($orig, $rep, $admin);
        $this->assertTrue($canceled);

        $orig->refresh();
        $pendingRefund->refresh();

        // 1. Refund pending diubah ke canceled (TIDAK dihapus) dan tidak ada refund aktual
        $this->assertSame(TransactionRefund::STATUS_CANCELED, $pendingRefund->status);
        $this->assertSame(VipTransaction::REFUND_NONE, $orig->refund_status);
        $this->assertFalse($orig->isRefunded());
        $this->assertNotNull(data_get($orig->meta, 'refund_queue_canceled.canceled_at'));

        // 2. Status layanan pelanggan = Berhasil, sementara status attempt lama tetap error & margin asli utuh
        $this->assertSame(VipTransaction::STATUS_ERROR, $orig->status);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $orig->display_status);
        $this->assertSame('Berhasil', CustomerOrderStatus::resolve($orig)['label']);
        $this->assertSame('23203542679527 . RefId: LAND2612315VIIBZTMFU', $orig->effectiveProviderSn());
        $this->assertSame(857, $orig->margin_snapshot);
        $this->assertSame(-30937, $rep->margin_snapshot);
        $this->assertSame($customer->id, $rep->customer_id); // relasi pelanggan asli dipertahankan

        // 3. Filter status & eksklusi owner replacement dari riwayat/statistik pelanggan
        $customerOrders = VipTransaction::where('customer_id', $customer->id)->excludeOwnerReplacements()->get();
        $this->assertCount(1, $customerOrders);
        $this->assertSame($orig->id, $customerOrders->first()->id);
        $this->assertSame([$orig->id], VipTransaction::where('customer_id', $customer->id)->excludeOwnerReplacements()->filterStatus('success')->pluck('id')->all());
        $this->assertSame([], VipTransaction::where('customer_id', $customer->id)->excludeOwnerReplacements()->filterStatus('error')->pluck('id')->all());

        $summary = CustomerOrderSummary::for($customer);
        $this->assertSame(29200, $summary['spent']);
        $this->assertSame(0, $summary['active']);

        // 4. Admin detail & proteksi: retry & refund WAJIB diblokir
        Http::fake();
        $this->actingAs($admin)->getJson(route('transactions.show', $orig))
            ->assertOk()
            ->assertJsonPath('data.status', 'success')
            ->assertJsonPath('data.fulfillment_status', 'error')
            ->assertJsonPath('data.has_completed_replacement', true)
            ->assertJsonPath('data.effective_provider_sn', $rep->provider_sn)
            ->assertJsonPath('data.retry.eligible', false);

        $this->actingAs($admin)->postJson(route('transactions.retry', $orig))->assertStatus(409);
        $this->actingAs($admin)->postJson(route('transactions.refund', $orig), [
            'status' => VipTransaction::REFUND_REFUNDED, 'amount' => 29406, 'method' => 'DANA', 'reason' => 'Coba refund',
        ])->assertStatus(409);
        Http::assertNothingSent();
    }
}
