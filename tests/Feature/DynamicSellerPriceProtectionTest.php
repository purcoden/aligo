<?php

namespace Tests\Feature;

use App\Models\Affiliate;
use App\Models\AffiliateSetting;
use App\Models\Customer;
use App\Models\PaymentSetting;
use App\Models\ServiceCategory;
use App\Models\TransactionRefund;
use App\Models\User;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Digiflazz\DigiflazzFulfillmentService;
use App\Services\Fulfillment\DynamicPriceProtectionService;
use App\Services\Payment\OrderAttention;
use App\Services\Payment\PaymentService;
use App\Services\Vipayment\OrderService;
use App\Support\ProgressivePricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DynamicSellerPriceProtectionTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK_SECRET = 'price-prot-wh-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'digiflazz.mode' => 'development',
            'digiflazz.fulfillment_enabled' => true,
            'digiflazz.allow_production_transactions' => false,
            'digiflazz.check_balance_before_dispatch' => false,
            'digiflazz.check_balance_on_price_decision' => true,
            'digiflazz.ca_bundle' => null,
            'digiflazz.retry_sleep_ms' => 0,
            'digiflazz.webhook_secret' => self::WEBHOOK_SECRET,
            'digiflazz.credentials.development' => ['username' => 'devuser', 'api_key' => 'devkey'],
            'digiflazz.credentials.production' => ['username' => 'produser', 'api_key' => 'prodkey'],
            'vipayment.enabled' => false,
            'duitku.merchant_code' => 'D25083',
            'duitku.api_key' => 'test-duitku-key',
            'duitku.is_production' => false,
            'cache.stores.file.path' => sys_get_temp_dir() . '/aligo-price-prot-test-' . static::class,
        ]);

        Cache::store('file')->flush();
        Cache::flush();
        Mail::fake();

        // Sinkronkan PaymentSetting uji dengan konfigurasi aktual Duitku Project 25083.
        $ps = PaymentSetting::current();
        $ps->fill([
            'qris_fee_flat'       => 0,
            'qris_fee_percent'    => 0.70,
            'dana_fee_type'       => 'percent',
            'dana_fee_value'      => 1.67,
            'ovo_fee_type'        => 'percent',
            'ovo_fee_value'       => 3.03,
            'shopeepay_fee_type'  => 'percent',
            'shopeepay_fee_value' => 4.00,
            'linkaja_fee_type'    => 'percent',
            'linkaja_fee_value'   => 1.67,
            'linkaja_fee_flat'    => 1,
            'bni_fee'             => 3000,
            'mandiri_fee'         => 4000,
            'alfamart_fee'        => 2500,
        ]);
        $ps->save();
    }

    private function createAdminUser(bool $canEdit = true): User
    {
        $roleId = DB::table('roles')->insertGetId([
            'name'       => $canEdit ? 'Admin Price Decision' : 'Viewer Price Decision',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $moduleId = DB::table('modules')->where('slug', 'transactions')->value('id');
        if (!$moduleId) {
            $moduleId = DB::table('modules')->insertGetId([
                'name'       => 'Transaksi',
                'slug'       => 'transactions',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('role_permissions')->insert([
            'role_id'    => $roleId,
            'module_id'  => $moduleId,
            'can_view'   => 1,
            'can_create' => $canEdit ? 1 : 0,
            'can_edit'   => $canEdit ? 1 : 0,
            'can_delete' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return User::create([
            'name'     => $canEdit ? 'Owner ALIGO' : 'Staf Viewer',
            'email'    => $canEdit ? 'owner-price@aligo.test' : 'viewer-price@aligo.test',
            'password' => bcrypt('Secret123!'),
            'role_id'  => $roleId,
        ]);
    }

    private function createService(array $over = [], ?string $catSlug = null, ?string $countryCode = null): VipService
    {
        $kind = $over['kind'] ?? VipService::KIND_GAME;
        $catName = $over['category'] ?? 'MOBILE LEGENDS';
        $cat = ServiceCategory::create([
            'kind'         => $kind,
            'name'         => $catName,
            'label'        => $catName,
            'slug'         => $catSlug ?? strtolower(preg_replace('/[^a-z0-9]+/i', '-', $catName)) . '-' . uniqid(),
            'country_code' => $countryCode,
            'sort_order'   => 1,
            'is_active'    => true,
        ]);

        $cost = (int) ($over['price_basic'] ?? 90158);
        $sell = ProgressivePricing::calculateSellPrice($cost, $cat->slug);

        return VipService::create(array_merge([
            'kind'                  => $kind,
            'provider'              => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id'   => $cat->id,
            'code'                  => 'SKU-' . strtoupper(substr(md5(uniqid('', true)), 0, 8)),
            'category'              => $catName,
            'country_scope'         => $countryCode ? VipService::SCOPE_INTL : VipService::SCOPE_ID,
            'seller_name'           => 'Diamond Store',
            'name'                  => 'Produk Uji',
            'price_basic'           => $cost,
            'price_premium'         => $cost,
            'price_special'         => $cost,
            'sell_price'            => $sell,
            'margin_type'           => 'flat',
            'margin_value'          => max(0, $sell - $cost),
            'status'                => 'available',
            'buyer_product_status'  => true,
            'seller_product_status' => true,
            'is_active'             => true,
        ], $over));
    }

    private function createPaidTransaction(VipService $service, array $over = []): VipTransaction
    {
        $sell = (int) ($over['sell_price'] ?? $service->sell_price);
        $cost = (int) ($over['cost_price'] ?? $service->price_basic);

        // Default: Duitku QRIS SP 0.70% gross-up (persis seperti Production Project 25083).
        $fee = array_key_exists('payment_fee', $over)
            ? (int) $over['payment_fee']
            : PaymentSetting::current()->feeFor('qris', $sell, 'qris');
        $paymentAmount = array_key_exists('payment_amount', $over)
            ? (int) $over['payment_amount']
            : ($sell + $fee);

        return VipTransaction::create(array_merge([
            'reference'            => 'ALG' . now()->format('ymdHis') . strtoupper(substr(md5(uniqid('', true)), 0, 6)),
            'vip_service_id'       => $service->id,
            'provider'             => VipService::PROVIDER_DIGIFLAZZ,
            'kind'                 => $service->kind,
            'service_code'         => $service->code,
            'service_name'         => $service->name,
            'target'               => '12345678',
            'zone'                 => '1234',
            'quantity'             => 1,
            'cost_price'           => $cost,
            'sell_price'           => $sell,
            'margin_snapshot'      => $sell - $cost,
            'status'               => VipTransaction::STATUS_PENDING,
            'payment_status'       => VipTransaction::PAY_PAID,
            'payment_gateway'      => VipTransaction::GATEWAY_DUITKU,
            'payment_group'        => VipTransaction::GROUP_QRIS,
            'payment_channel_code' => 'qris',
            'payment_method'       => 'SP',
            'payment_fee'          => $fee,
            'payment_amount'       => $paymentAmount,
            'channel'              => VipTransaction::CHANNEL_WEB,
            'customer_name'        => 'Budi Pelanggan',
            'customer_email'       => 'budi@aligo.test',
            'paid_at'              => now(),
        ], $over));
    }

    // =========================================================================
    // SKENARIO 1: Harga seller turun -> keuntungan bertambah otomatis
    // =========================================================================
    public function test_scenario_1_seller_price_drops_auto_proceeds_and_increases_profit(): void
    {
        $svc = $this->createService(['price_basic' => 28343, 'name' => 'Weekly Diamond Pass']);
        $tx = $this->createPaidTransaction($svc, ['cost_price' => 28343, 'sell_price' => 29200]);

        // Seller menurunkan harga modal menjadi Rp27.800 (hemat Rp543).
        $svc->update(['price_basic' => 27800]);

        Http::fake([
            '*/v1/transaction' => fn ($req) => Http::response([
                'data' => [
                    'ref_id'           => $req['ref_id'],
                    'buyer_sku_code'   => $req['buyer_sku_code'],
                    'customer_no'      => $req['customer_no'],
                    'status'           => 'Sukses',
                    'rc'               => '00',
                    'sn'               => 'SN-DROP-OK',
                    'message'          => 'Transaksi Sukses',
                    'price'            => 27800,
                    'buyer_last_saldo' => 200000,
                ],
            ]),
        ]);

        $res = app(OrderService::class)->fulfill($tx);

        $this->assertSame(VipTransaction::STATUS_SUCCESS, $res->status);
        $this->assertSame(27800, (int) $res->cost_price);
        $this->assertSame(29200, (int) $res->sell_price); // Harga pelanggan tetap tidak berubah
        $this->assertSame(1400, (int) $res->margin_snapshot); // Naik dari 857 -> 1400 (+543)
        $this->assertSame('decreased', data_get($res->meta, 'price_protection.price_direction'));
        $this->assertFalse($res->isAwaitingPriceDecision());
        Http::assertSentCount(1);
    }

    // =========================================================================
    // SKENARIO 2: Harga seller naik, keuntungan Rp500 -> otomatis lanjut
    // =========================================================================
    public function test_scenario_2_seller_price_rises_with_500_net_profit_auto_proceeds(): void
    {
        $svc = $this->createService(['price_basic' => 90158, 'name' => 'Aniimo Monthly Pass']);
        $tx = $this->createPaidTransaction($svc, [
            'cost_price'     => 90158,
            'sell_price'     => 92500,
            'payment_fee'    => 653,
            'payment_amount' => 93153,
            'meta'           => ['duitku_actual_fee' => 652], // net_revenue = 92501
        ]);

        // Seller naik ke 92.001 -> keuntungan bersih = 92.501 - 92.001 = Rp500 (>= Rp50).
        $svc->update(['price_basic' => 92001]);

        $capturedMaxPrice = null;
        Http::fake([
            '*/v1/transaction' => function ($req) use (&$capturedMaxPrice) {
                $capturedMaxPrice = $req['max_price'];

                return Http::response([
                    'data' => [
                        'ref_id'           => $req['ref_id'],
                        'buyer_sku_code'   => $req['buyer_sku_code'],
                        'customer_no'      => $req['customer_no'],
                        'status'           => 'Sukses',
                        'rc'               => '00',
                        'sn'               => 'SN-RISE-500-OK',
                        'message'          => 'Transaksi Sukses',
                        'price'            => 92001,
                        'buyer_last_saldo' => 150000,
                    ],
                ]);
            },
        ]);

        $res = app(OrderService::class)->fulfill($tx);

        $this->assertSame(VipTransaction::STATUS_SUCCESS, $res->status);
        $this->assertSame(92451, $capturedMaxPrice); // safe_auto_max_price = 92501 - 50
        $this->assertSame(92001, (int) $res->cost_price);
        $this->assertSame(92500, (int) $res->sell_price); // Tidak menagih tambahan pelanggan
        $this->assertSame(500, (int) data_get($res->meta, 'price_protection.net_profit'));
        $this->assertFalse($res->isAwaitingPriceDecision());
        Http::assertSentCount(1);
    }

    // =========================================================================
    // SKENARIO 3: Keuntungan tepat Rp50 -> otomatis lanjut (+ verifikasi gateway fee tanpa double-count)
    // =========================================================================
    public function test_scenario_3_exact_50_net_profit_auto_proceeds_with_exact_duitku_fee_math(): void
    {
        $svc = $this->createService(['price_basic' => 28343, 'name' => 'MLBB WDP']);
        // Duitku QRIS SP: sell=29.200, payment_fee=206, payment_amount=29.406, duitku_fee=206 -> net_revenue=29.200.
        $tx = $this->createPaidTransaction($svc, [
            'cost_price'     => 28343,
            'sell_price'     => 29200,
            'payment_fee'    => 206,
            'payment_amount' => 29406,
        ]);

        // Modal naik ke 29.150 -> net_profit = 29.200 - 29.150 = tepat Rp50.
        $svc->update(['price_basic' => 29150]);

        $eval = app(DynamicPriceProtectionService::class)->evaluate($tx, 29150);
        $this->assertSame(206, $eval['gateway_fee']);
        $this->assertSame(29200, $eval['net_revenue']); // Tidak double-count!
        $this->assertSame(50, $eval['net_profit']);
        $this->assertSame(DynamicPriceProtectionService::DECISION_AUTO_PROCEED, $eval['decision']);

        Http::fake([
            '*/v1/transaction' => fn ($req) => Http::response([
                'data' => [
                    'ref_id' => $req['ref_id'], 'buyer_sku_code' => $req['buyer_sku_code'], 'customer_no' => $req['customer_no'],
                    'status' => 'Sukses', 'rc' => '00', 'sn' => 'SN-EXACT-50', 'message' => 'Transaksi Sukses', 'price' => 29150,
                ],
            ]),
        ]);

        $res = app(OrderService::class)->fulfill($tx);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $res->status);
        $this->assertSame(29150, (int) $res->cost_price);
        Http::assertSentCount(1);
    }

    // =========================================================================
    // SKENARIO 4: Keuntungan Rp40 (< Rp50) -> masuk Antrean Keputusan Admin
    // =========================================================================
    public function test_scenario_4_net_profit_40_enters_admin_decision_queue_without_dispatch_or_refund(): void
    {
        $admin = $this->createAdminUser(true);
        $svc = $this->createService(['price_basic' => 28343, 'name' => 'MLBB WDP']);
        $tx = $this->createPaidTransaction($svc, [
            'cost_price'     => 28343,
            'sell_price'     => 29200,
            'payment_fee'    => 206,
            'payment_amount' => 29406,
        ]);

        // Modal naik ke 29.160 -> net_profit = 29.200 - 29.160 = Rp40 (< Rp50).
        $svc->update(['price_basic' => 29160]);

        Http::fake();

        $res = app(OrderService::class)->fulfill($tx);

        Http::assertNothingSent(); // TIDAK dikirim otomatis ke supplier!
        $this->assertTrue($res->isAwaitingPriceDecision());
        $this->assertSame(VipTransaction::DISPATCH_PRICE_HOLD, $res->dispatch_state);
        $this->assertSame(VipTransaction::STATUS_WAITING, $res->status);
        $this->assertNull($res->trx_id);
        $this->assertSame(VipTransaction::REFUND_NONE, $res->refund_status); // TIDAK auto-refund!
        $this->assertSame(OrderAttention::PRICE_PROTECTION_HOLD, $res->attention_reason);
        $this->assertSame(40, (int) data_get($res->meta, 'price_decision.net_profit'));
        $this->assertFalse((bool) data_get($res->meta, 'price_decision.is_loss'));

        // Tampil pada Dashboard Admin & API Detail Transaksi dengan rincian lengkap.
        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Antrean Keputusan Harga Seller')
            ->assertSee($res->reference)
            ->assertSee('Budi Pelanggan');

        $this->actingAs($admin)->getJson(route('transactions.show', $res))
            ->assertOk()
            ->assertJsonPath('data.awaiting_price_decision', true)
            ->assertJsonPath('data.price_decision.original_cost_price', 28343)
            ->assertJsonPath('data.price_decision.actual_cost_price', 29160)
            ->assertJsonPath('data.price_decision.gateway_fee', 206)
            ->assertJsonPath('data.price_decision.net_profit', 40)
            ->assertJsonPath('data.retry.eligible', false);
    }

    // =========================================================================
    // SKENARIO 5: Keuntungan Rp0 dan negatif (-Rp100) -> antrean admin + peringatan kerugian
    // =========================================================================
    public function test_scenario_5_zero_and_negative_profit_hold_with_explicit_loss_warning(): void
    {
        $admin = $this->createAdminUser(true);

        // 5A: Profit Rp0
        $svcZero = $this->createService(['price_basic' => 28343, 'code' => 'SKU-ZERO']);
        $txZero = $this->createPaidTransaction($svcZero, [
            'cost_price' => 28343, 'sell_price' => 29200, 'payment_fee' => 206, 'payment_amount' => 29406,
        ]);
        $svcZero->update(['price_basic' => 29200]); // net_profit = 0

        // 5B: Profit negatif -Rp100
        $svcLoss = $this->createService(['price_basic' => 28343, 'code' => 'SKU-LOSS']);
        $txLoss = $this->createPaidTransaction($svcLoss, [
            'cost_price' => 28343, 'sell_price' => 29200, 'payment_fee' => 206, 'payment_amount' => 29406,
        ]);
        $svcLoss->update(['price_basic' => 29300]); // net_profit = -100

        Http::fake();

        $resZero = app(OrderService::class)->fulfill($txZero);
        $resLoss = app(OrderService::class)->fulfill($txLoss);

        Http::assertNothingSent();

        $this->assertTrue($resZero->isAwaitingPriceDecision());
        $this->assertSame(0, (int) data_get($resZero->meta, 'price_decision.net_profit'));
        $this->assertTrue((bool) data_get($resZero->meta, 'price_decision.is_zero_profit'));

        $this->assertTrue($resLoss->isAwaitingPriceDecision());
        $this->assertSame(-100, (int) data_get($resLoss->meta, 'price_decision.net_profit'));
        $this->assertTrue((bool) data_get($resLoss->meta, 'price_decision.is_loss'));
        $this->assertTrue((bool) data_get($resLoss->meta, 'price_decision.requires_loss_confirmation'));

        // Admin menekan LANJUTKAN pada transaksi rugi TANPA konfirmasi kerugian -> wajib ditolak (409).
        $this->actingAs($admin)
            ->postJson(route('transactions.price-decision', $resLoss), [
                'action'       => 'continue',
                'confirm_loss' => false,
            ])
            ->assertStatus(409);

        Http::assertNotSent(fn ($req) => str_contains($req->url(), '/v1/transaction'));
        $this->assertTrue($resLoss->fresh()->isAwaitingPriceDecision());
    }

    // =========================================================================
    // SKENARIO 6: Admin memilih LANJUTKAN (cek saldo + konfirmasi rugi) & JANGAN LANJUTKAN
    // =========================================================================
    public function test_scenario_6_admin_continue_and_cancel_decisions_with_balance_check_and_auth(): void
    {
        $admin = $this->createAdminUser(true);
        $viewer = $this->createAdminUser(false);

        // --- 6A: Admin LANJUTKAN dengan transaksi rugi -Rp100 ---
        $svcA = $this->createService(['price_basic' => 28343, 'code' => 'SKU-ADMIN-CONT']);
        $txA = $this->createPaidTransaction($svcA, [
            'cost_price' => 28343, 'sell_price' => 29200, 'payment_fee' => 206, 'payment_amount' => 29406,
        ]);
        $svcA->update(['price_basic' => 29300]); // net_profit = -100
        app(OrderService::class)->fulfill($txA);
        $txA->refresh();

        // Guard otorisasi: guest (401) & viewer tanpa izin edit (403) ditolak.
        $this->postJson(route('transactions.price-decision', $txA), ['action' => 'continue', 'confirm_loss' => true])
            ->assertStatus(401);
        $this->flushSession();
        $this->actingAs($viewer)
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->postJson(route('transactions.price-decision', $txA), ['action' => 'continue', 'confirm_loss' => true])
            ->assertStatus(403);
        $this->flushSession();

        // Stateful HTTP fake: awalnya saldo kurang (10.000), lalu saldo cukup (500.000).
        $currentBalance = 10000;
        $sentTransactions = [];
        Http::fake([
            '*/v1/cek-saldo'   => function () use (&$currentBalance) {
                return Http::response(['data' => ['deposit' => $currentBalance]]);
            },
            '*/v1/price-list'  => Http::response(['data' => [[
                'buyer_sku_code' => 'SKU-ADMIN-CONT', 'price' => 29300, 'seller_name' => 'Diamond Store',
                'seller_product_status' => true, 'buyer_product_status' => true,
            ]]]),
            '*/v1/transaction' => function ($req) use (&$sentTransactions) {
                $sentTransactions[] = $req->data();

                return Http::response([
                    'data' => [
                        'ref_id'           => $req['ref_id'],
                        'buyer_sku_code'   => $req['buyer_sku_code'],
                        'customer_no'      => $req['customer_no'],
                        'status'           => 'Sukses',
                        'rc'               => '00',
                        'sn'               => 'SN-ADMIN-APPROVED-01',
                        'message'          => 'Transaksi Sukses',
                        'price'            => 29300,
                        'buyer_last_saldo' => 470700,
                    ],
                ]);
            },
        ]);

        // Cek saldo kurang -> ditolak (409), tetap di antrean, tidak kirim /transaction & tidak auto top-up.
        $this->actingAs($admin)
            ->postJson(route('transactions.price-decision', $txA), [
                'action'       => 'continue',
                'confirm_loss' => true,
                'note'         => 'Owner setuju subsidi Rp100',
            ])
            ->assertStatus(409);

        $this->assertTrue($txA->fresh()->isAwaitingPriceDecision());
        $this->assertCount(0, $sentTransactions);

        // Setelah saldo cukup -> LANJUTKAN berhasil dengan SKU & seller yang sama, max_price = 29300.
        $currentBalance = 500000;

        $this->actingAs($admin)
            ->postJson(route('transactions.price-decision', $txA), [
                'action'       => 'continue',
                'confirm_loss' => true,
                'note'         => 'Owner setuju subsidi Rp100',
            ])
            ->assertOk()
            ->assertJsonPath('status', VipTransaction::STATUS_SUCCESS)
            ->assertJsonPath('provider_sn', 'SN-ADMIN-APPROVED-01')
            ->assertJsonPath('awaiting_price_decision', false);

        $txA->refresh();
        $this->assertSame(29300, (int) $txA->cost_price);
        $this->assertSame(29200, (int) $txA->sell_price); // Harga pelanggan tetap
        $this->assertSame('approved', data_get($txA->meta, 'price_decision.state'));
        $this->assertSame($admin->id, data_get($txA->meta, 'price_decision.decided_by'));
        $this->assertSame(-100, data_get($txA->meta, 'price_decision.estimated_net_profit'));
        $this->assertCount(1, $sentTransactions);
        $this->assertSame('SKU-ADMIN-CONT', $sentTransactions[0]['buyer_sku_code']);
        $this->assertSame(29300, $sentTransactions[0]['max_price']);

        // Klik kedua pada transaksi yang sudah diputuskan WAJIB ditolak (409, anti-double-send).
        $this->actingAs($admin)
            ->postJson(route('transactions.price-decision', $txA), [
                'action'       => 'continue',
                'confirm_loss' => true,
            ])
            ->assertStatus(409);

        // --- 6B: Admin JANGAN LANJUTKAN -> PURE NO-OP (zero side effects!) ---
        $svcB = $this->createService(['price_basic' => 28343, 'code' => 'SKU-ADMIN-CANCEL']);
        $txB = $this->createPaidTransaction($svcB, [
            'cost_price' => 28343, 'sell_price' => 29200, 'payment_fee' => 206, 'payment_amount' => 29406,
        ]);
        $svcB->update(['price_basic' => 30500]); // rugi Rp1.300
        app(OrderService::class)->fulfill($txB);
        $txB->refresh();

        $snapshotBefore = [
            'status'         => $txB->status,
            'payment_status' => $txB->payment_status,
            'refund_status'  => $txB->refund_status,
            'dispatch_state' => $txB->dispatch_state,
            'cost_price'     => $txB->cost_price,
            'sell_price'     => $txB->sell_price,
            'trx_id'         => $txB->trx_id,
            'meta'           => $txB->meta,
            'updated_at'     => $txB->updated_at?->toIso8601String(),
        ];
        $refundCountBefore = TransactionRefund::count();
        $txCountBeforeCancel = count($sentTransactions);

        $this->actingAs($admin)
            ->postJson(route('transactions.price-decision', $txB), [
                'action' => 'cancel',
            ])
            ->assertOk()
            ->assertJsonPath('no_op', true)
            ->assertJsonPath('status', VipTransaction::STATUS_WAITING)
            ->assertJsonPath('refund_status', VipTransaction::REFUND_NONE)
            ->assertJsonPath('awaiting_price_decision', true);

        // Pastikan ZERO efek sistem: tidak kirim ke Digiflazz, tidak batal, tidak refund,
        // tidak mengubah status/antrean/data/meta, tidak kirim email untuk txB, tetap bisa diputuskan nanti.
        $this->assertCount($txCountBeforeCancel, $sentTransactions);
        $this->assertSame($refundCountBefore, TransactionRefund::count());
        Mail::assertNotSent(\App\Mail\OrderStatusUpdatedMail::class, fn ($m) => $m->transaction->id === $txB->id);
        Mail::assertNotSent(\App\Mail\OrderFulfilledMail::class, fn ($m) => $m->transaction->id === $txB->id);

        $txB->refresh();
        $this->assertTrue($txB->isAwaitingPriceDecision());
        $this->assertSame($snapshotBefore['status'], $txB->status);
        $this->assertSame($snapshotBefore['payment_status'], $txB->payment_status);
        $this->assertSame($snapshotBefore['refund_status'], $txB->refund_status);
        $this->assertSame($snapshotBefore['dispatch_state'], $txB->dispatch_state);
        $this->assertSame($snapshotBefore['cost_price'], $txB->cost_price);
        $this->assertSame($snapshotBefore['sell_price'], $txB->sell_price);
        $this->assertSame($snapshotBefore['trx_id'], $txB->trx_id);
        $this->assertSame($snapshotBefore['meta'], $txB->meta);
        $this->assertSame($snapshotBefore['updated_at'], $txB->updated_at?->toIso8601String());
        $this->assertDatabaseMissing('transaction_refunds', [
            'vip_transaction_id' => $txB->id,
        ]);

        // Dapat tetap diputuskan kemudian menggunakan LANJUTKAN!
        $this->actingAs($admin)
            ->postJson(route('transactions.price-decision', $txB), [
                'action'       => 'continue',
                'confirm_loss' => true,
                'note'         => 'Diputuskan belakangan oleh admin',
            ])
            ->assertOk()
            ->assertJsonPath('status', VipTransaction::STATUS_SUCCESS);
    }

    // =========================================================================
    // SKENARIO 7: Race condition RC 69, harga naik berulang, retry, webhook ganda, reconcile & lock paralel
    // =========================================================================
    public function test_scenario_7_rc69_race_repeated_hikes_reconcile_guards_duplicate_webhook_and_locks(): void
    {
        $admin = $this->createAdminUser(true);
        $svc = $this->createService(['price_basic' => 90158, 'code' => 'SKU-RACE-69']);
        $tx = $this->createPaidTransaction($svc, [
            'cost_price'     => 90158,
            'sell_price'     => 92500,
            'payment_fee'    => 653,
            'payment_amount' => 93153,
            'meta'           => ['duitku_actual_fee' => 652], // net_revenue=92501, safe_auto_max=92451
        ]);

        // Stateful HTTP fake untuk 3 fase: (1) RC 69 @ 92.470, (2) RC 69 lagi @ 92.600, (3) Pending @ 92.600.
        $stage = 1;
        $livePricelistPrice = 92470;
        $txCalls = 0;

        Http::fake([
            '*/v1/cek-saldo' => Http::response(['data' => ['deposit' => 500000]]),
            '*/v1/price-list' => function () use (&$livePricelistPrice) {
                return Http::response([
                    'data' => [[
                        'buyer_sku_code'        => 'SKU-RACE-69',
                        'price'                 => $livePricelistPrice,
                        'seller_name'           => 'Diamond Store',
                        'seller_product_status' => true,
                        'buyer_product_status'  => true,
                    ]],
                ]);
            },
            '*/v1/transaction' => function ($req) use (&$stage, &$txCalls) {
                $txCalls++;
                if ($stage === 1) {
                    return Http::response([
                        'data' => [
                            'ref_id' => $req['ref_id'], 'buyer_sku_code' => $req['buyer_sku_code'], 'customer_no' => $req['customer_no'],
                            'status' => 'Gagal', 'rc' => '69', 'message' => 'Harga seller lebih besar dari ketentuan harga Buyer',
                            'price' => 92470,
                        ],
                    ]);
                }
                if ($stage === 2) {
                    return Http::response([
                        'data' => [
                            'ref_id' => $req['ref_id'], 'buyer_sku_code' => $req['buyer_sku_code'], 'customer_no' => $req['customer_no'],
                            'status' => 'Gagal', 'rc' => '69', 'message' => 'Harga seller lebih besar dari ketentuan harga Buyer',
                            'price' => 92600,
                        ],
                    ]);
                }

                return Http::response([
                    'data' => [
                        'ref_id' => $req['ref_id'], 'buyer_sku_code' => $req['buyer_sku_code'], 'customer_no' => $req['customer_no'],
                        'status' => 'Pending', 'rc' => '03', 'message' => 'Transaksi Pending', 'price' => 92600,
                    ],
                ]);
            },
        ]);

        // 1. Race condition: saat pre-check DB masih 90158, tetapi saat /v1/transaction dikirim
        //    seller mendadak menaikkan harga ke 92.470 (profit Rp31 < Rp50) -> Digiflazz tolak RC 69.
        $held = app(OrderService::class)->fulfill($tx);

        // RC 69 wajib masuk Antrean Keputusan Admin, BUKAN error final & BUKAN pending refund!
        $this->assertTrue($held->isAwaitingPriceDecision());
        $this->assertSame(VipTransaction::DISPATCH_PRICE_HOLD, $held->dispatch_state);
        $this->assertSame(VipTransaction::STATUS_WAITING, $held->status);
        $this->assertSame(VipTransaction::REFUND_NONE, $held->refund_status);
        $this->assertSame(92470, (int) data_get($held->meta, 'price_decision.actual_cost_price'));
        $this->assertSame(31, (int) data_get($held->meta, 'price_decision.net_profit'));
        $this->assertSame(1, $txCalls);

        // 2. Pastikan digiflazz:reconcile, tombol retry, manual refund, dan lock paralel
        //    TIDAK PERNAH mengirim ulang atau me-refund transaksi yang sedang price_hold!
        $held->created_at = now()->subHours(2);
        $held->save();

        $this->artisan('digiflazz:reconcile')->assertSuccessful();
        $this->assertSame(1, $txCalls);

        // Tombol retry ditolak (409)
        $this->actingAs($admin)->postJson(route('transactions.retry', $held))->assertStatus(409);

        // Manual refund ditolak (409) sebelum admin memilih JANGAN LANJUTKAN
        $this->actingAs($admin)->postJson(route('transactions.refund', $held), [
            'status' => VipTransaction::REFUND_REFUNDED,
            'amount' => 93153,
            'method' => 'DANA via WA',
            'reason' => 'Tes blokir refund saat price_hold',
        ])->assertStatus(409);

        // Lock paralel / double-click pada decidePrice ditolak (429)
        $lock = Cache::lock('admin-price-decision:' . $held->id, 30);
        $this->assertTrue($lock->get());
        try {
            $this->actingAs($admin)->postJson(route('transactions.price-decision', $held), [
                'action' => 'continue',
            ])->assertStatus(429);
        } finally {
            $lock->release();
        }
        $this->assertSame(1, $txCalls);

        // 3. Harga naik KEDUA KALINYA saat admin klik LANJUTKAN (92.470 -> 92.600, RC 69 lagi!)
        Cache::store('file')->flush();
        $stage = 2;
        $livePricelistPrice = 92470;

        $this->actingAs($admin)->postJson(route('transactions.price-decision', $held), [
            'action' => 'continue',
            'note'   => 'Coba lanjutkan pada modal 92470',
        ])->assertOk()->assertJsonPath('awaiting_price_decision', true);

        $held->refresh();
        $this->assertTrue($held->isAwaitingPriceDecision());
        $this->assertSame(92600, (int) data_get($held->meta, 'price_decision.actual_cost_price'));
        $this->assertSame(-99, (int) data_get($held->meta, 'price_decision.net_profit'));
        $this->assertGreaterThanOrEqual(3, count((array) data_get($held->meta, 'price_decision_history', [])));

        // 4. Admin menyetujui harga baru 92.600 dengan confirm_loss=true -> Pending -> Webhook Sukses + Webhook Ganda idempoten!
        Cache::store('file')->flush();
        $stage = 3;
        $livePricelistPrice = 92600;

        $this->actingAs($admin)->postJson(route('transactions.price-decision', $held), [
            'action'       => 'continue',
            'confirm_loss' => true,
            'note'         => 'Owner setuju subsidi -Rp99',
        ])->assertOk()->assertJsonPath('status', VipTransaction::STATUS_PROCESSING);

        $held->refresh();
        $latestRef = $held->provider_ref_id;
        $this->assertStringEndsWith('-R2', $latestRef);

        // Webhook sukses + webhook duplikat idempoten
        $whBody = json_encode(['data' => [
            'ref_id' => $latestRef, 'buyer_sku_code' => 'SKU-RACE-69', 'customer_no' => '123456781234',
            'status' => 'Sukses', 'rc' => '00', 'sn' => 'SN-FINAL-RACE-OK', 'price' => 92600, 'message' => 'Transaksi Sukses',
        ]]);
        $sig = 'sha1=' . hash_hmac('sha1', $whBody, self::WEBHOOK_SECRET);

        $this->call('POST', '/webhooks/digiflazz', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE' => $sig], $whBody)
            ->assertOk()->assertJson(['message' => 'applied']);
        $this->call('POST', '/webhooks/digiflazz', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE' => $sig], $whBody)
            ->assertOk()->assertJson(['message' => 'duplicate']);

        $this->assertSame(VipTransaction::STATUS_SUCCESS, $held->fresh()->status);
        $this->assertSame('SN-FINAL-RACE-OK', $held->fresh()->provider_sn);
    }

    // =========================================================================
    // SKENARIO 8: Berlaku universal untuk SEMUA kategori produk, termasuk INTL
    // =========================================================================
    public function test_scenario_8_universal_coverage_across_all_categories_including_intl(): void
    {
        $categories = [
            ['kind' => VipService::KIND_GAME,    'category' => 'MOBILE LEGENDS',         'slug' => 'mobile-legends',          'country' => null, 'cost' => 1616,  'target' => '12345678',    'zone' => '1234'],
            ['kind' => VipService::KIND_GAME,    'category' => 'Mobile Legends (Malaysia)', 'slug' => 'mobile-legends-malaysia', 'country' => 'MY', 'cost' => 18500, 'target' => '88776655',    'zone' => '2001'],
            ['kind' => VipService::KIND_GAME,    'category' => 'PUBG Mobile (Thailand)', 'slug' => 'pubg-mobile-thailand',    'country' => 'TH', 'cost' => 42000, 'target' => '5123456789',  'zone' => null],
            ['kind' => VipService::KIND_GAME,    'category' => 'Free Fire (Singapore)',  'slug' => 'free-fire-singapore',     'country' => 'SG', 'cost' => 14000, 'target' => '1122334455',  'zone' => null],
            ['kind' => VipService::KIND_GAME,    'category' => 'Mobile Legends (Japan)', 'slug' => 'mobile-legends-japan',    'country' => 'JP', 'cost' => 24000, 'target' => '99887766',    'zone' => '5001'],
            ['kind' => VipService::KIND_PREPAID, 'category' => 'TELKOMSEL',              'slug' => 'telkomsel',               'country' => null, 'cost' => 10200, 'target' => '081234567890','zone' => null],
            ['kind' => VipService::KIND_PREPAID, 'category' => 'DANA',                   'slug' => 'dana',                    'country' => null, 'cost' => 50500, 'target' => '081234567890','zone' => null],
            ['kind' => VipService::KIND_PREPAID, 'category' => 'PLN',                    'slug' => 'pln',                     'country' => null, 'cost' => 20100, 'target' => '51234567890', 'zone' => null],
            ['kind' => VipService::KIND_PREPAID, 'category' => 'GOOGLE PLAY INDONESIA',  'slug' => 'google-play-indonesia',   'country' => null, 'cost' => 49000, 'target' => '081234567890','zone' => null],
        ];

        $protection = app(DynamicPriceProtectionService::class);

        $expectedMaxPerSku = [];
        $txCount = 0;
        Http::fake([
            '*/v1/transaction' => function ($req) use (&$expectedMaxPerSku, &$txCount) {
                $txCount++;
                $sku = $req['buyer_sku_code'];

                return Http::response([
                    'data' => [
                        'ref_id' => $req['ref_id'], 'buyer_sku_code' => $sku, 'customer_no' => $req['customer_no'],
                        'status' => 'Sukses', 'rc' => '00', 'sn' => 'SN-OK-' . $sku,
                        'price' => $expectedMaxPerSku[$sku] ?? 1000, 'message' => 'Transaksi Sukses',
                    ],
                ]);
            },
        ]);

        foreach ($categories as $idx => $spec) {
            $svc = $this->createService([
                'kind'        => $spec['kind'],
                'category'    => $spec['category'],
                'price_basic' => $spec['cost'],
                'code'        => 'UNIV-' . $idx,
                'name'        => $spec['category'] . ' Item',
            ], $spec['slug'], $spec['country']);

            // Pastikan ProgressivePricing tetap utuh dan tidak diubah.
            $expectedSell = ProgressivePricing::calculateSellPrice($spec['cost'], $spec['slug']);
            $this->assertSame($expectedSell, (int) $svc->sell_price, "ProgressivePricing mismatch on {$spec['category']}");

            // A. Kenaikan modal hingga net_profit = Rp50 -> auto_proceed
            $txOk = $this->createPaidTransaction($svc, [
                'target' => $spec['target'],
                'zone'   => $spec['zone'],
            ]);
            $netRevOk = $protection->resolveNetRevenue($txOk)['net_revenue'];
            $expectedMaxPerSku['UNIV-' . $idx] = $netRevOk - 50;
            $svc->update(['price_basic' => $netRevOk - 50]);

            $beforeOk = $txCount;
            $resOk = app(OrderService::class)->fulfill($txOk);
            $this->assertSame(VipTransaction::STATUS_SUCCESS, $resOk->status, "Expected auto-proceed on {$spec['category']}");
            $this->assertSame($beforeOk + 1, $txCount);

            // B. Kenaikan modal hingga net_profit = Rp40 -> admin hold (ZERO dispatch!)
            $txHold = $this->createPaidTransaction($svc, [
                'cost_price' => $spec['cost'],
                'sell_price' => $expectedSell,
                'target'     => $spec['target'],
                'zone'       => $spec['zone'],
            ]);
            $netRevHold = $protection->resolveNetRevenue($txHold)['net_revenue'];
            $svc->update(['price_basic' => $netRevHold - 40]);

            $beforeHold = $txCount;
            $resHold = app(OrderService::class)->fulfill($txHold);
            $this->assertSame($beforeHold, $txCount, "Expected zero dispatch on hold for {$spec['category']}");
            $this->assertTrue($resHold->isAwaitingPriceDecision(), "Expected admin hold on {$spec['category']}");
            $this->assertSame(40, (int) data_get($resHold->meta, 'price_decision.net_profit'));
        }
    }

    // =========================================================================
    // SKENARIO TAMBAHAN: Akurasi biaya Duitku multi-channel, biaya affiliate, & pre-dispatch balance guard
    // =========================================================================
    public function test_duitku_multichannel_fee_affiliate_commission_and_precheck_balance_guard(): void
    {
        $protection = app(DynamicPriceProtectionService::class);

        // 1. DANA (DA 1.67%): sell=6400, pay_fee=128, pay_amt=6528 -> duitku_fee=109 -> net_revenue=6419
        $svc = $this->createService(['price_basic' => 6000, 'code' => 'SKU-FEE-TEST']);
        $txDana = $this->createPaidTransaction($svc, [
            'cost_price' => 6000, 'sell_price' => 6400, 'payment_group' => VipTransaction::GROUP_EWALLET,
            'payment_channel_code' => 'dana', 'payment_method' => 'DA', 'payment_fee' => 128, 'payment_amount' => 6528,
        ]);
        $evalDana = $protection->evaluate($txDana, 6000);
        $this->assertSame(109, $evalDana['gateway_fee']);
        $this->assertSame(6419, $evalDana['net_revenue']);
        $this->assertSame(419, $evalDana['net_profit']);

        // 2. BNI VA (I1 Rp3.000 flat) di mana merchant menanggung fee (customer payment_fee = 0):
        $txVaMerchantAbsorbed = $this->createPaidTransaction($svc, [
            'cost_price' => 245000, 'sell_price' => 248000, 'payment_group' => VipTransaction::GROUP_VIRTUAL_ACCOUNT,
            'payment_channel_code' => 'bni', 'payment_method' => 'I1', 'payment_fee' => 0, 'payment_amount' => 248000,
        ]);
        $evalVa = $protection->evaluate($txVaMerchantAbsorbed, 245000);
        $this->assertSame(3000, $evalVa['gateway_fee']);
        $this->assertSame(245000, $evalVa['net_revenue']);
        $this->assertSame(0, $evalVa['net_profit']); // 245.000 - 245.000 = Rp0 -> harus hold admin!
        $this->assertSame(DynamicPriceProtectionService::DECISION_ADMIN_REQUIRED, $evalVa['decision']);

        // 3. Affiliate commission ikut dihitung sebagai biaya variabel lain:
        AffiliateSetting::current()->update(['is_enabled' => true, 'commission_percent' => 20.0, 'min_margin_rupiah' => 200]);
        $affOwner = Customer::create(['name' => 'Aff Owner', 'username' => 'affowner', 'email' => 'aff@aligo.test', 'phone' => '08111111111', 'password' => bcrypt('x')]);
        $affiliate = Affiliate::create(['customer_id' => $affOwner->id, 'referral_code' => 'ALGAFF1', 'status' => Affiliate::STATUS_ACTIVE, 'terms_accepted_at' => now()]);

        $txAff = $this->createPaidTransaction($svc, [
            'cost_price' => 10000, 'sell_price' => 10300, 'payment_gateway' => null, 'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_fee' => 0, 'payment_amount' => 10300, 'affiliate_id' => $affiliate->id, 'customer_email' => 'buyer2@aligo.test',
        ]);
        // Margin = 10300 - 10100 = 200 (>= min_margin 200) -> komisi 20% = 40 -> net_profit = 10300 - 10100 - 40 = 160
        $evalAff = $protection->evaluate($txAff, 10100);
        $this->assertSame(40, $evalAff['affiliate_commission']);
        $this->assertSame(160, $evalAff['net_profit']);

        // 4. Pre-dispatch balance check: bila saldo Digiflazz kurang, tahan di DISPATCH_BALANCE tanpa mengirim /transaction.
        config(['digiflazz.check_balance_before_dispatch' => true]);
        $svcBal = $this->createService(['price_basic' => 28000, 'code' => 'SKU-BAL-CHECK']);
        $txBal = $this->createPaidTransaction($svcBal, ['cost_price' => 28000, 'sell_price' => 29200]);
        Http::fake([
            '*/v1/cek-saldo' => Http::response(['data' => ['deposit' => 5000]]),
        ]);

        $resBal = app(OrderService::class)->fulfill($txBal);
        $this->assertSame(VipTransaction::DISPATCH_BALANCE, $resBal->dispatch_state);
        $this->assertNull($resBal->trx_id);
        Http::assertNotSent(fn ($req) => str_contains($req->url(), '/v1/transaction'));
    }

    // =========================================================================
    // SKENARIO 9 (FINAL HARDENING PART 3): Isolasi DISPATCH_BALANCE & DISPATCH_PRICE_HOLD dari Pelanggan
    // =========================================================================
    public function test_internal_balance_and_price_hold_never_leak_to_customer_ui_api_or_email(): void
    {
        $presenter = app(\App\Services\Fulfillment\CustomerFulfillmentPresenter::class);

        Http::fake([
            '*/v1/cek-saldo' => Http::response(['data' => ['deposit' => 5000]]),
        ]);

        // 9A: DISPATCH_PRICE_HOLD
        $svcPrice = $this->createService(['price_basic' => 28343, 'code' => 'SKU-ISOL-PRICE']);
        $txPrice = $this->createPaidTransaction($svcPrice, [
            'cost_price' => 28343, 'sell_price' => 29200, 'payment_fee' => 206, 'payment_amount' => 29406,
        ]);
        $svcPrice->update(['price_basic' => 29300]); // rugi -100
        $heldPrice = app(OrderService::class)->fulfill($txPrice);

        $this->assertTrue($heldPrice->isAwaitingPriceDecision());
        $this->assertNull($heldPrice->note); // Tidak boleh bocor ke kolom note
        Mail::assertNothingSent();

        // Presenter & API status pelanggan harus tetap netral (escalated=false, tanpa bocoran internal)
        $apiPrice = $presenter->forApi($heldPrice, true);
        $this->assertSame('processing', $apiPrice['status']);
        $this->assertFalse($apiPrice['escalated']);
        $this->assertSame('Pesanan sedang diproses', $apiPrice['title']);

        $statusRespPrice = $this->getJson(route('storefront.payment.status', $heldPrice->reference));
        $statusRespPrice->assertOk()
            ->assertJsonPath('data.fulfillment.status', 'processing')
            ->assertJsonPath('data.fulfillment.escalated', false);
        $bodyPrice = strtolower($statusRespPrice->getContent());
        foreach (['price_hold', 'keputusan', 'modal', 'saldo', 'seller', 'rugi'] as $leak) {
            $this->assertStringNotContainsString($leak, $bodyPrice);
        }

        // SendTransactionalOrderMailJob EVENT_TOPUP_FAILED wajib memblokir pengiriman email gagal saat price_hold
        (new \App\Jobs\SendTransactionalOrderMailJob($heldPrice->id, \App\Support\TransactionalMailIdempotency::EVENT_TOPUP_FAILED))->handle();
        Mail::assertNothingSent();

        // 9B: DISPATCH_BALANCE
        config(['digiflazz.check_balance_before_dispatch' => true]);
        $svcBal = $this->createService(['price_basic' => 28000, 'code' => 'SKU-ISOL-BAL']);
        $txBal = $this->createPaidTransaction($svcBal, ['cost_price' => 28000, 'sell_price' => 29200]);

        $heldBal = app(OrderService::class)->fulfill($txBal);
        $this->assertSame(VipTransaction::DISPATCH_BALANCE, $heldBal->dispatch_state);
        $this->assertSame(OrderAttention::BALANCE_SHORTAGE, $heldBal->attention_reason);
        $this->assertNull($heldBal->note); // Tidak boleh bocor saldo Digiflazz ke kolom note
        $this->assertSame(VipTransaction::STATUS_PROCESSING, $heldBal->display_status);
        Mail::assertNothingSent();

        $apiBal = $presenter->forApi($heldBal, true);
        $this->assertSame('processing', $apiBal['status']);
        $this->assertFalse($apiBal['escalated']);

        $statusRespBal = $this->getJson(route('storefront.payment.status', $heldBal->reference));
        $statusRespBal->assertOk()
            ->assertJsonPath('data.fulfillment.status', 'processing')
            ->assertJsonPath('data.fulfillment.escalated', false);
        $bodyBal = strtolower($statusRespBal->getContent());
        foreach (['balance', 'saldo', 'digiflazz', '5.000', '5000'] as $leak) {
            $this->assertStringNotContainsString($leak, $bodyBal);
        }

        // SendTransactionalOrderMailJob EVENT_TOPUP_FAILED wajib memblokir email gagal saat DISPATCH_BALANCE
        (new \App\Jobs\SendTransactionalOrderMailJob($heldBal->id, \App\Support\TransactionalMailIdempotency::EVENT_TOPUP_FAILED))->handle();
        Mail::assertNothingSent();
    }

    // =========================================================================
    // SKENARIO 10 (FINAL HARDENING PART 4): Klasifikasi Retryable Kirim Ulang + Price/Balance Guards
    // =========================================================================
    public function test_retry_blocks_non_retryable_rc_balance_hold_success_and_enforces_price_protection_and_balance(): void
    {
        $admin = $this->createAdminUser(true);
        $svc = $this->createService(['price_basic' => 28343, 'code' => 'SKU-RETRY-RULES']);
        $fulfillment = app(DigiflazzFulfillmentService::class);

        // 10A: Non-retryable RC (14 salah nomor, 43 SKU nonaktif, 54 salah nomor, 68 stok habis, 69 harga) -> DITOLAK (409)
        foreach (['14', '43', '54', '68', '69'] as $nonRetryRc) {
            $txNon = $this->createPaidTransaction($svc, [
                'status'           => VipTransaction::STATUS_ERROR,
                'provider_rc'      => $nonRetryRc,
                'provider_ref_id'  => 'FVR-NON-' . $nonRetryRc,
                'trx_id'           => 'FVR-NON-' . $nonRetryRc,
                'meta'             => ['provider_dispatch' => ['state' => VipTransaction::DISPATCH_ACCEPTED, 'rc' => $nonRetryRc]],
            ]);
            $elig = $fulfillment->retryEligibility($txNon);
            $this->assertFalse($elig['eligible'], "RC {$nonRetryRc} tidak boleh retryable");
            $this->actingAs($admin)->postJson(route('transactions.retry', $txNon))->assertStatus(409);
        }

        // 10B: Transaksi DISPATCH_BALANCE, STATUS_SUCCESS, dan STATUS_PROCESSING -> DITOLAK (409)
        $txBalance = $this->createPaidTransaction($svc, [
            'status'      => VipTransaction::STATUS_PENDING,
            'provider_rc' => '44',
            'meta'        => ['provider_dispatch' => ['state' => VipTransaction::DISPATCH_BALANCE, 'rc' => '44']],
        ]);
        $this->assertFalse($fulfillment->canRetryFailed($txBalance));
        $this->actingAs($admin)->postJson(route('transactions.retry', $txBalance))->assertStatus(409);

        $txSuccess = $this->createPaidTransaction($svc, [
            'status'          => VipTransaction::STATUS_SUCCESS,
            'provider_rc'     => '00',
            'provider_ref_id' => 'FVR-OK-1',
            'trx_id'          => 'FVR-OK-1',
        ]);
        $this->assertFalse($fulfillment->canRetryFailed($txSuccess));
        $this->actingAs($admin)->postJson(route('transactions.retry', $txSuccess))->assertStatus(409);

        // 10C: Retry pada RC 02 (retryable) TIDAK BOLEH melewati proteksi harga Rp50!
        $txRetryPrice = $this->createPaidTransaction($svc, [
            'cost_price'      => 28343,
            'sell_price'      => 29200,
            'payment_fee'     => 206,
            'payment_amount'  => 29406,
            'status'          => VipTransaction::STATUS_ERROR,
            'provider_rc'     => '02',
            'provider_ref_id' => 'FVR-RETRY-PRICE-R1',
            'trx_id'          => 'FVR-RETRY-PRICE-R1',
            'meta'            => [
                'provider_request'  => ['ref_id' => 'FVR-RETRY-PRICE-R1', 'buyer_sku_code' => $svc->code, 'customer_no' => '123456781234', 'max_price' => 29150],
                'provider_dispatch' => ['state' => VipTransaction::DISPATCH_ACCEPTED, 'rc' => '02'],
            ],
        ]);
        // Seller menaikkan harga menjadi 29.260 (rugi -Rp60 < Rp50)
        $svc->update(['price_basic' => 29260]);

        $sentRefs = [];
        Http::fake([
            '*/v1/transaction' => function ($req) use (&$sentRefs) {
                $sentRefs[] = $req['ref_id'];

                return Http::response([
                    'data' => [
                        'ref_id' => $req['ref_id'], 'buyer_sku_code' => $req['buyer_sku_code'], 'customer_no' => $req['customer_no'],
                        'status' => 'Gagal', 'rc' => '02', 'message' => 'Transaksi Gagal', 'sn' => '',
                    ],
                ]);
            },
            '*/v1/cek-saldo' => Http::response(['data' => ['deposit' => 5000]]),
        ]);

        $this->actingAs($admin)->postJson(route('transactions.retry', $txRetryPrice))
            ->assertOk()
            ->assertJsonPath('awaiting_price_decision', true);

        // Hanya 1 request ke Digiflazz (live check -R1); ZERO request -R2 karena tertahan proteksi harga Rp50!
        $this->assertSame(['FVR-RETRY-PRICE-R1'], $sentRefs);
        $txRetryPrice->refresh();
        $this->assertTrue($txRetryPrice->isAwaitingPriceDecision());
        $this->assertSame(-60, (int) data_get($txRetryPrice->meta, 'price_decision.net_profit'));

        // 10D: Retry pada RC 70 (retryable) dengan profit aman tetapi saldo Digiflazz kurang -> DITOLAK (409) tanpa kirim -R2
        config(['digiflazz.check_balance_on_retry' => true]);
        $svc->update(['price_basic' => 28343]); // profit aman
        $txRetryLowBal = $this->createPaidTransaction($svc, [
            'cost_price'      => 28343,
            'sell_price'      => 29200,
            'payment_fee'     => 206,
            'payment_amount'  => 29406,
            'status'          => VipTransaction::STATUS_ERROR,
            'provider_rc'     => '70',
            'provider_ref_id' => 'FVR-RETRY-LOWBAL-R1',
            'trx_id'          => 'FVR-RETRY-LOWBAL-R1',
            'meta'            => [
                'provider_request'  => ['ref_id' => 'FVR-RETRY-LOWBAL-R1', 'buyer_sku_code' => $svc->code, 'customer_no' => '123456781234', 'max_price' => 29150],
                'provider_dispatch' => ['state' => VipTransaction::DISPATCH_ACCEPTED, 'rc' => '70'],
            ],
        ]);

        $this->actingAs($admin)->postJson(route('transactions.retry', $txRetryLowBal))
            ->assertStatus(409);

        // Hanya live status check -R1; ZERO -R2 karena saldo 5.000 < modal 28.343
        $this->assertSame(['FVR-RETRY-PRICE-R1', 'FVR-RETRY-LOWBAL-R1'], $sentRefs);
        $this->assertSame('FVR-RETRY-LOWBAL-R1', $txRetryLowBal->fresh()->provider_ref_id);
    }
}
