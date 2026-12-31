<?php

namespace Tests\Feature;

use App\Models\DigiflazzBalanceCheck;
use App\Models\DigiflazzRecoveryLog;
use App\Models\Module;
use App\Models\Role;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Digiflazz\DigiflazzBalanceRecoveryService;
use App\Services\Digiflazz\DigiflazzFulfillmentService;
use App\Services\Fulfillment\CustomerFulfillmentPresenter;
use App\Services\Payment\OrderAttention;
use App\Support\Heartbeat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DigiflazzBalanceRecoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Cache::flush();
        VipTransaction::resetRecoveryColumnCache();

        config([
            'digiflazz.mode'                               => 'development',
            'digiflazz.fulfillment_enabled'                => true,
            'digiflazz.auto_recovery_enabled'              => true,
            'digiflazz.check_balance_before_dispatch'      => true,
            'digiflazz.recovery_max_attempts'              => 3,
            'digiflazz.recovery_retry_cooldown_seconds'    => 120,
            'digiflazz.credentials.development.username'   => 'devuser',
            'digiflazz.credentials.development.api_key'    => 'devkey',
            'digiflazz.base_url'                           => 'https://api.digiflazz.com/v1',
            'digiflazz.pricelist_cache_seconds'            => 0,
        ]);
    }

    private function createService(string $code = 'ml86', int $cost = 20000, int $sell = 21000, string $catSlug = 'mobile-legends'): VipService
    {
        $cat = ServiceCategory::firstOrCreate(
            ['slug' => $catSlug],
            ['name' => 'Mobile Legends', 'label' => 'Mobile Legends', 'kind' => 'game', 'is_active' => true]
        );

        return VipService::create([
            'provider'            => VipService::PROVIDER_DIGIFLAZZ,
            'kind'                => 'game',
            'category'            => 'Mobile Legends',
            'service_category_id' => $cat->id,
            'code'                => $code,
            'name'                => 'Mobile Legends 86 Diamonds',
            'price_basic'         => $cost,
            'sell_price'          => $sell,
            'margin_type'         => 'flat',
            'margin_value'        => max(0, $sell - $cost),
            'status'              => 'available',
            'is_active'           => true,
        ]);
    }

    private function createPaidTransaction(VipService $svc, array $overrides = []): VipTransaction
    {
        $ref = $overrides['reference'] ?? ('ALG-REC-' . strtoupper(bin2hex(random_bytes(4))));

        return VipTransaction::create(array_merge([
            'reference'            => $ref,
            'provider'             => VipService::PROVIDER_DIGIFLAZZ,
            'kind'                 => 'game',
            'vip_service_id'       => $svc->id,
            'service_code'         => $svc->code,
            'service_name'         => $svc->name,
            'target'               => '12345678',
            'zone'                 => '1234',
            'quantity'             => 1,
            'cost_price'           => (int) $svc->price_basic,
            'sell_price'           => (int) $svc->sell_price,
            'margin_snapshot'      => (int) $svc->sell_price - (int) $svc->price_basic,
            'status'               => VipTransaction::STATUS_PENDING,
            'channel'              => VipTransaction::CHANNEL_WEB,
            'payment_status'       => VipTransaction::PAY_PAID,
            'payment_gateway'      => VipTransaction::GATEWAY_DUITKU,
            'payment_group'        => VipTransaction::GROUP_QRIS,
            'payment_channel_code' => 'SP',
            'payment_fee'          => 150,
            'payment_amount'       => (int) $svc->sell_price + 150,
            'paid_at'              => now()->subMinutes(5),
            'customer_name'        => 'Pelanggan Uji',
            'customer_email'       => 'uji@example.com',
            'meta'                 => ['duitku_actual_fee' => 150],
        ], $overrides));
    }

    private function createAdminUser(bool $canEdit = true): User
    {
        $role = Role::create(['name' => $canEdit ? 'Recovery Admin' : 'Recovery Viewer']);
        $mod = Module::firstOrCreate(['slug' => 'transactions'], ['name' => 'Transaksi']);
        DB::table('role_permissions')->insert([
            'role_id'    => $role->id,
            'module_id'  => $mod->id,
            'can_view'   => 1,
            'can_create' => $canEdit ? 1 : 0,
            'can_edit'   => $canEdit ? 1 : 0,
            'can_delete' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return User::factory()->create(['role_id' => $role->id]);
    }

    public function test_insufficient_balance_queues_waiting_supplier_balance_without_losing_data_or_leaking_to_customer(): void
    {
        $svc = $this->createService('ml86', 20000, 21000);
        $tx = $this->createPaidTransaction($svc);

        Http::fake([
            '*/v1/cek-saldo' => Http::response(['data' => ['deposit' => 5000]], 200),
            '*/v1/transaction' => Http::response(['data' => ['status' => 'Gagal', 'rc' => '44', 'message' => 'Saldo tidak cukup']], 200),
        ]);

        app(DigiflazzFulfillmentService::class)->fulfill($tx);
        $tx->refresh();

        $this->assertSame(VipTransaction::RECOVERY_WAITING_BALANCE, $tx->recovery_status);
        $this->assertSame(VipTransaction::DISPATCH_BALANCE, $tx->dispatch_state);
        $this->assertSame(VipTransaction::STATUS_PENDING, $tx->status);
        $this->assertSame(VipTransaction::PAY_PAID, $tx->payment_status);
        $this->assertSame(20500, (int) $tx->sell_price); // ProgressivePricing(20000) = 20500
        $this->assertSame(20000, (int) $tx->cost_price);
        $this->assertSame('ml86', $tx->service_code);
        $this->assertNotNull($tx->recovery_failed_at);
        $this->assertSame(5000, (int) $tx->buyer_last_saldo);
        $this->assertSame(VipTransaction::REFUND_NONE, $tx->refund_status ?? VipTransaction::REFUND_NONE);
        $this->assertNull($tx->note);

        // Pelanggan tetap melihat status netral (tidak gagal permanen & tidak bocor info saldo)
        $presented = app(CustomerFulfillmentPresenter::class)->forApi($tx, true);
        $this->assertSame('processing', $presented['status']);
        $this->assertFalse($presented['escalated']);
        $this->assertSame('processing', $tx->display_status);
        Mail::assertNothingSent();

        // Log audit queued tercatat
        $this->assertDatabaseHas('digiflazz_recovery_logs', [
            'vip_transaction_id' => $tx->id,
            'event'              => 'queued',
            'recovery_status'    => VipTransaction::RECOVERY_WAITING_BALANCE,
            'supplier_balance'   => 5000,
        ]);
    }

    public function test_rc44_from_digiflazz_transaction_also_queues_waiting_supplier_balance(): void
    {
        config(['digiflazz.check_balance_before_dispatch' => false]);
        $svc = $this->createService('ff70', 10000, 10500);
        $tx = $this->createPaidTransaction($svc);

        Http::fake([
            '*/v1/transaction' => Http::response([
                'data' => [
                    'ref_id'           => 'FVR-' . $tx->reference,
                    'status'           => 'Gagal',
                    'rc'               => '44',
                    'message'          => 'Saldo tidak cukup',
                    'price'            => 10000,
                    'buyer_last_saldo' => 3200,
                ],
            ], 200),
        ]);

        app(DigiflazzFulfillmentService::class)->fulfill($tx);
        $tx->refresh();

        $this->assertSame(VipTransaction::RECOVERY_WAITING_BALANCE, $tx->recovery_status);
        $this->assertSame(VipTransaction::DISPATCH_BALANCE, $tx->dispatch_state);
        $this->assertSame('44', $tx->provider_rc);
        $this->assertSame(3200, (int) $tx->buyer_last_saldo);
        $this->assertNull($tx->trx_id);
        $this->assertNotSame(VipTransaction::STATUS_ERROR, $tx->status);
    }

    public function test_multiple_queued_orders_partial_deposit_then_full_deposit_auto_recovers_cleanly(): void
    {
        $svcA = $this->createService('sku_a', 20000, 21000);
        $svcB = $this->createService('sku_b', 30000, 31500);
        $svcC = $this->createService('sku_c', 15000, 16000);

        $txA = $this->createPaidTransaction($svcA, ['reference' => 'ALG-Q-A']);
        $txB = $this->createPaidTransaction($svcB, ['reference' => 'ALG-Q-B']);
        $txC = $this->createPaidTransaction($svcC, ['reference' => 'ALG-Q-C']);

        $recovery = app(DigiflazzBalanceRecoveryService::class);
        foreach ([[$txA, 20000], [$txB, 30000], [$txC, 15000]] as $idx => [$tx, $cost]) {
            $tx->forceFill([
                'meta' => array_merge((array) $tx->meta, ['provider_dispatch' => ['state' => VipTransaction::DISPATCH_BALANCE, 'at' => now()->subMinutes(15 - $idx)->toIso8601String()]]),
            ])->save();
            $recovery->recordWaitingForBalance($tx, 5000, $cost, '44', 'Saldo kurang');
        }

        // Tahap 1: Deposit masih kurang untuk semua (saldo Rp10.000)
        $currentBalance = 10000;
        $dispatchedRefs = [];

        Http::fake([
            '*/v1/cek-saldo' => function () use (&$currentBalance) {
                return Http::response(['data' => ['deposit' => $currentBalance]], 200);
            },
            '*/v1/price-list' => Http::response([
                'data' => [
                    ['buyer_sku_code' => 'sku_a', 'price' => 20000, 'seller_name' => 'Gameland', 'buyer_product_status' => true, 'seller_product_status' => true],
                    ['buyer_sku_code' => 'sku_b', 'price' => 30000, 'seller_name' => 'Gameland', 'buyer_product_status' => true, 'seller_product_status' => true],
                    ['buyer_sku_code' => 'sku_c', 'price' => 15000, 'seller_name' => 'Gameland', 'buyer_product_status' => true, 'seller_product_status' => true],
                ],
            ], 200),
            '*/v1/transaction' => function ($req) use (&$dispatchedRefs, &$currentBalance) {
                $body = $req->data();
                $dispatchedRefs[] = $body['ref_id'];
                $cost = match ($body['buyer_sku_code']) {
                    'sku_a' => 20000,
                    'sku_b' => 30000,
                    default => 15000,
                };
                $currentBalance = max(0, $currentBalance - $cost);

                return Http::response([
                    'data' => [
                        'ref_id'           => $body['ref_id'],
                        'status'           => 'Sukses',
                        'rc'               => '00',
                        'sn'               => 'SN-' . $body['ref_id'],
                        'price'            => $cost,
                        'buyer_last_saldo' => $currentBalance,
                    ],
                ], 200);
            },
        ]);

        $res1 = $recovery->runAutoRecovery(DigiflazzBalanceCheck::TRIGGER_SCHEDULER);
        $this->assertTrue($res1['balance_ok']);
        $this->assertSame(10000, $res1['balance']);
        $this->assertSame(0, $res1['recovered']);
        $this->assertSame(3, $res1['still_waiting']);
        $this->assertCount(0, $dispatchedRefs);

        // Tahap 2: Owner deposit sebagian -> saldo Rp40.000 (cukup untuk A=20k + C=15k, B=30k tetap antre!)
        $currentBalance = 40000;
        $res2 = $recovery->runAutoRecovery(DigiflazzBalanceCheck::TRIGGER_SCHEDULER);
        $this->assertSame(2, $res2['recovered']);
        $this->assertSame(1, $res2['still_waiting']);
        $this->assertSame(VipTransaction::RECOVERY_RECOVERED, $txA->refresh()->recovery_status);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $txA->status);
        $this->assertSame(VipTransaction::RECOVERY_WAITING_BALANCE, $txB->refresh()->recovery_status);
        $this->assertSame(VipTransaction::RECOVERY_RECOVERED, $txC->refresh()->recovery_status);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $txC->status);
        $this->assertCount(2, $dispatchedRefs);

        // Tahap 3: Owner deposit tambahan -> saldo Rp100.000 -> transaksi B otomatis pulih lewat scheduler command!
        $currentBalance = 100000;
        $this->artisan('digiflazz:recover-balance')->assertSuccessful();
        $txB->refresh();
        $this->assertSame(VipTransaction::RECOVERY_RECOVERED, $txB->recovery_status);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $txB->status);
        $this->assertNotNull($txB->recovered_at);
        $this->assertCount(3, $dispatchedRefs);
        $this->assertNotNull(Heartbeat::last(Heartbeat::DIGIFLAZZ_RECOVERY));
    }

    public function test_price_increase_during_queue_escalates_to_price_hold_and_needs_admin_review(): void
    {
        $svc = $this->createService('ml_hike', 20000, 21000);
        $tx = $this->createPaidTransaction($svc);
        $tx->forceFill([
            'meta' => array_merge((array) $tx->meta, ['provider_dispatch' => ['state' => VipTransaction::DISPATCH_BALANCE, 'at' => now()->subMinutes(10)->toIso8601String()]]),
        ])->save();

        $recovery = app(DigiflazzBalanceRecoveryService::class);
        $recovery->recordWaitingForBalance($tx, 5000, 20000, '44', 'Saldo kurang');

        $txSent = false;
        Http::fake([
            '*/v1/cek-saldo' => Http::response(['data' => ['deposit' => 500000]], 200),
            // Modal naik dari Rp20.000 -> Rp21.500 (rugi -Rp500 < Rp50!)
            '*/v1/price-list' => Http::response([
                'data' => [
                    ['buyer_sku_code' => 'ml_hike', 'price' => 21500, 'seller_name' => 'Gameland', 'buyer_product_status' => true, 'seller_product_status' => true],
                ],
            ], 200),
            '*/v1/transaction' => function () use (&$txSent) {
                $txSent = true;

                return Http::response(['data' => ['status' => 'Sukses', 'rc' => '00']], 200);
            },
        ]);

        $res = $recovery->runAutoRecovery(DigiflazzBalanceCheck::TRIGGER_SCHEDULER);
        $tx->refresh();

        $this->assertFalse($txSent, 'Transaksi dengan profit < Rp50 TIDAK boleh dikirim otomatis!');
        $this->assertSame(1, $res['needs_review']);
        $this->assertSame(VipTransaction::RECOVERY_NEEDS_REVIEW, $tx->recovery_status);
        $this->assertSame(VipTransaction::DISPATCH_PRICE_HOLD, $tx->dispatch_state);
        $this->assertTrue($tx->isAwaitingPriceDecision());
        $this->assertDatabaseHas('digiflazz_recovery_logs', [
            'vip_transaction_id' => $tx->id,
            'event'              => 'price_hold_escalated',
            'recovery_status'    => VipTransaction::RECOVERY_NEEDS_REVIEW,
        ]);
    }

    public function test_api_timeout_on_balance_check_and_transaction_dispatch_are_handled_safely(): void
    {
        $svc = $this->createService('ml_to', 20000, 21000);
        $tx = $this->createPaidTransaction($svc);
        $tx->forceFill([
            'meta' => array_merge((array) $tx->meta, ['provider_dispatch' => ['state' => VipTransaction::DISPATCH_BALANCE, 'at' => now()->subMinutes(10)->toIso8601String()]]),
        ])->save();

        $recovery = app(DigiflazzBalanceRecoveryService::class);
        $recovery->recordWaitingForBalance($tx, 5000, 20000, '44', 'Saldo kurang');

        $mode = 'balance_timeout';
        Http::fake([
            '*/v1/cek-saldo' => function () use (&$mode) {
                if ($mode === 'balance_timeout') {
                    throw new ConnectionException('cURL error 28: Operation timed out');
                }

                return Http::response(['data' => ['deposit' => 250000]], 200);
            },
            '*/v1/price-list' => Http::response([
                'data' => [['buyer_sku_code' => 'ml_to', 'price' => 20000, 'seller_name' => 'Gameland', 'buyer_product_status' => true, 'seller_product_status' => true]],
            ], 200),
            '*/v1/transaction' => function () {
                throw new ConnectionException('cURL error 28: Transaction timed out');
            },
        ]);

        // 1. Timeout saat cek-saldo -> tercatat error, transaksi tetap aman di waiting_supplier_balance
        $res1 = $recovery->runAutoRecovery(DigiflazzBalanceCheck::TRIGGER_SCHEDULER);
        $this->assertFalse($res1['balance_ok']);
        $this->assertSame(VipTransaction::RECOVERY_WAITING_BALANCE, $tx->refresh()->recovery_status);
        $this->assertDatabaseHas('digiflazz_balance_checks', ['status' => DigiflazzBalanceCheck::STATUS_ERROR]);

        // 2. Cek saldo OK, tetapi /transaction timeout -> ambigu & eskalasi ke needs_admin_review tanpa buat ref baru
        $mode = 'tx_timeout';
        $res2 = $recovery->runAutoRecovery(DigiflazzBalanceCheck::TRIGGER_SCHEDULER);
        $tx->refresh();
        $this->assertSame(1, $res2['needs_review']);
        $this->assertSame(VipTransaction::RECOVERY_NEEDS_REVIEW, $tx->recovery_status);
        $this->assertSame(VipTransaction::DISPATCH_AMBIGUOUS, $tx->dispatch_state);
        $this->assertDatabaseHas('digiflazz_recovery_logs', [
            'vip_transaction_id' => $tx->id,
            'event'              => 'api_timeout',
            'recovery_status'    => VipTransaction::RECOVERY_NEEDS_REVIEW,
        ]);
    }

    public function test_already_succeeded_transaction_is_never_dispatched_again(): void
    {
        $svc = $this->createService('ml_done', 20000, 21000);
        $tx = $this->createPaidTransaction($svc, [
            'status'          => VipTransaction::STATUS_SUCCESS,
            'trx_id'          => 'FVR-EXISTING-OK',
            'provider_ref_id' => 'FVR-EXISTING-OK',
            'recovery_status' => VipTransaction::RECOVERY_WAITING_BALANCE,
            'recovery_failed_at' => now()->subMinutes(10),
        ]);

        $txCalled = false;
        Http::fake([
            '*/v1/cek-saldo' => Http::response(['data' => ['deposit' => 500000]], 200),
            '*/v1/transaction' => function () use (&$txCalled) {
                $txCalled = true;

                return Http::response(['data' => ['status' => 'Sukses', 'rc' => '00']], 200);
            },
        ]);

        $res = app(DigiflazzBalanceRecoveryService::class)->runAutoRecovery(DigiflazzBalanceCheck::TRIGGER_SCHEDULER);
        $tx->refresh();

        $this->assertFalse($txCalled, 'Transaksi yang sudah Sukses TIDAK boleh dikirim ulang!');
        $this->assertSame(1, $res['recovered']);
        $this->assertSame(VipTransaction::RECOVERY_RECOVERED, $tx->recovery_status);
        $this->assertDatabaseHas('digiflazz_recovery_logs', [
            'vip_transaction_id' => $tx->id,
            'event'              => 'already_succeeded',
        ]);
    }

    public function test_concurrent_cron_lock_and_retry_limit_and_cooldown_protection(): void
    {
        $svc = $this->createService('ml_lock', 20000, 21000);
        $tx = $this->createPaidTransaction($svc);
        $tx->forceFill([
            'meta' => array_merge((array) $tx->meta, ['provider_dispatch' => ['state' => VipTransaction::DISPATCH_BALANCE, 'at' => now()->subMinutes(10)->toIso8601String()]]),
        ])->save();

        $recovery = app(DigiflazzBalanceRecoveryService::class);
        $recovery->recordWaitingForBalance($tx, 5000, 20000, '44', 'Saldo kurang');

        $httpHits = 0;
        Http::fake([
            '*/v1/cek-saldo' => function () use (&$httpHits) {
                $httpHits++;

                return Http::response(['data' => ['deposit' => 100000]], 200);
            },
            '*/v1/price-list' => Http::response([
                'data' => [['buyer_sku_code' => 'ml_lock', 'price' => 20000, 'seller_name' => 'Gameland', 'buyer_product_status' => true, 'seller_product_status' => true]],
            ], 200),
            '*/v1/transaction' => Http::response([
                'data' => ['ref_id' => 'FVR-' . $tx->reference, 'status' => 'Gagal', 'rc' => '44', 'message' => 'Saldo tidak cukup', 'buyer_last_saldo' => 1000],
            ], 200),
        ]);

        // 1. Simulasikan cron bersamaan: global lock sudah dipegang worker lain -> 0 HTTP hit!
        $heldLock = Cache::lock(DigiflazzBalanceRecoveryService::GLOBAL_LOCK_KEY, 60);
        $this->assertTrue($heldLock->get());
        try {
            $lockedRes = $recovery->runAutoRecovery(DigiflazzBalanceCheck::TRIGGER_SCHEDULER);
            $this->assertTrue($lockedRes['skipped_locked']);
            $this->assertSame(0, $httpHits);
        } finally {
            $heldLock->release();
        }

        // 2. Uji cooldown: setelah attempt #1 baru saja jalan, cron berikutnya dalam <120 detik dilewati
        config(['digiflazz.recovery_max_attempts' => 2, 'digiflazz.recovery_retry_cooldown_seconds' => 120]);
        $r1 = $recovery->runAutoRecovery(DigiflazzBalanceCheck::TRIGGER_SCHEDULER);
        $this->assertSame(1, $tx->refresh()->recovery_attempts);
        $this->assertSame(1, $r1['still_waiting']);

        $rCool = $recovery->runAutoRecovery(DigiflazzBalanceCheck::TRIGGER_SCHEDULER);
        $this->assertSame(1, $rCool['skipped_cooldown']);
        $this->assertSame(1, $tx->refresh()->recovery_attempts);

        // 3. Setelah melewati cooldown, attempt #2 gagal RC 44 -> mencapai batas max_attempts (2) -> eskalasi ke needs_admin_review!
        $tx->forceFill(['recovery_last_attempt_at' => Carbon::now()->subMinutes(5)])->save();
        $r2 = $recovery->runAutoRecovery(DigiflazzBalanceCheck::TRIGGER_SCHEDULER);
        $tx->refresh();
        $this->assertSame(2, $tx->recovery_attempts);
        $this->assertSame(VipTransaction::RECOVERY_NEEDS_REVIEW, $tx->recovery_status);
        $this->assertSame(1, $r2['needs_review']);
        $this->assertDatabaseHas('digiflazz_recovery_logs', [
            'vip_transaction_id' => $tx->id,
            'event'              => 'retry_limit_exceeded',
        ]);
    }

    public function test_async_pending_recovery_transitions_to_recovered_on_webhook_success(): void
    {
        $svc = $this->createService('ml_async', 20000, 21000);
        $tx = $this->createPaidTransaction($svc);
        $tx->forceFill([
            'meta' => array_merge((array) $tx->meta, ['provider_dispatch' => ['state' => VipTransaction::DISPATCH_BALANCE, 'at' => now()->subMinutes(10)->toIso8601String()]]),
        ])->save();

        $recovery = app(DigiflazzBalanceRecoveryService::class);
        $recovery->recordWaitingForBalance($tx, 5000, 20000, '44', 'Saldo kurang');

        Http::fake([
            '*/v1/cek-saldo' => Http::response(['data' => ['deposit' => 250000]], 200),
            '*/v1/price-list' => Http::response([
                'data' => [['buyer_sku_code' => 'ml_async', 'price' => 20000, 'seller_name' => 'Gameland', 'buyer_product_status' => true, 'seller_product_status' => true]],
            ], 200),
            '*/v1/transaction' => Http::response([
                'data' => ['ref_id' => 'FVR-' . $tx->reference, 'status' => 'Pending', 'rc' => '03', 'price' => 20000, 'buyer_last_saldo' => 230000],
            ], 200),
        ]);

        $res = $recovery->runAutoRecovery(DigiflazzBalanceCheck::TRIGGER_SCHEDULER);
        $tx->refresh();
        $this->assertSame(1, $res['recovering']);
        $this->assertSame(VipTransaction::RECOVERY_RECOVERING, $tx->recovery_status);

        // Webhook sukses masuk
        $applied = app(DigiflazzFulfillmentService::class)->applyCallback($tx, [
            'ref_id'         => $tx->provider_ref_id,
            'buyer_sku_code' => 'ml_async',
            'customer_no'    => data_get($tx->meta, 'provider_request.customer_no'),
            'status'         => 'Sukses',
            'rc'             => '00',
            'sn'             => 'SN-ASYNC-OK',
            'price'          => 20000,
        ]);

        $this->assertSame('applied', $applied);
        $tx->refresh();
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $tx->status);
        $this->assertSame(VipTransaction::RECOVERY_RECOVERED, $tx->recovery_status);
        $this->assertNotNull($tx->recovered_at);
    }

    public function test_admin_transactions_page_uses_minimalist_labels_single_retry_popup_and_clean_detail_modal(): void
    {
        $admin = $this->createAdminUser(true);
        $viewer = $this->createAdminUser(false);

        $svc = $this->createService('ml_ui', 20000, 20500);

        DigiflazzBalanceCheck::create([
            'checked_at'    => now()->subMinutes(2),
            'balance'       => 12500,
            'status'        => DigiflazzBalanceCheck::STATUS_OK,
            'trigger'       => DigiflazzBalanceCheck::TRIGGER_SCHEDULER,
            'waiting_count' => 1,
        ]);

        // 1. Kategori 1: Margin < Rp50 (DISPATCH_PRICE_HOLD)
        $txPrice = $this->createPaidTransaction($svc, [
            'reference' => 'ALG-ISSUE-PRICE',
            'status'    => VipTransaction::STATUS_WAITING,
            'meta'      => [
                'provider_dispatch' => ['state' => VipTransaction::DISPATCH_PRICE_HOLD, 'rc' => '69'],
                'price_decision'    => [
                    'state'               => 'pending',
                    'original_cost_price' => 20000,
                    'actual_cost_price'   => 20800,
                    'net_profit'          => -300,
                    'detected_at'         => now()->subMinutes(8)->toIso8601String(),
                ],
                'attention' => ['reason' => OrderAttention::PRICE_PROTECTION_HOLD],
            ],
        ]);

        // 2. Kategori 2: Saldo Digiflazz tidak mencukupi (waiting_supplier_balance)
        $txBal = $this->createPaidTransaction($svc, ['reference' => 'ALG-ISSUE-BAL']);
        $txBal->forceFill([
            'meta' => array_merge((array) $txBal->meta, ['provider_dispatch' => ['state' => VipTransaction::DISPATCH_BALANCE, 'at' => now()->subMinutes(10)->toIso8601String()]]),
        ])->save();
        app(DigiflazzBalanceRecoveryService::class)->recordWaitingForBalance($txBal, 12500, 20000, '44', 'Saldo Digiflazz belum mencukupi (RC 44).');

        // 3. Kategori 3: Kegagalan seller/provider (RC 02 retryable)
        $txProv = $this->createPaidTransaction($svc, [
            'reference'        => 'ALG-ISSUE-PROV',
            'provider_ref_id'  => 'FVR-ALG-ISSUE-PROV',
            'provider_rc'      => '02',
            'provider_message' => 'Transaksi Gagal oleh seller',
            'status'           => VipTransaction::STATUS_ERROR,
            'meta'             => ['provider_dispatch' => ['state' => VipTransaction::DISPATCH_ACCEPTED, 'rc' => '02']],
        ]);

        // 4. Transaksi normal sukses (tanpa kendala)
        $txOk = $this->createPaidTransaction($svc, [
            'reference' => 'ALG-ISSUE-OK',
            'trx_id'    => 'FVR-ALG-ISSUE-OK',
            'status'    => VipTransaction::STATUS_SUCCESS,
        ]);

        // Route halaman khusus /admin/digiflazz-recovery tetap 404
        $this->actingAs($admin)->get('/admin/digiflazz-recovery')->assertNotFound();

        // Halaman Transaksi bersih: TIDAK ada panel "Kendala Transaksi" maupun blok provider/retry/antrean di Detail Transaksi
        $this->actingAs($admin)
            ->get(route('transactions.index'))
            ->assertOk()
            ->assertDontSee('Recovery Digiflazz')
            ->assertDontSee('Kendala Transaksi (')
            ->assertDontSee('trxBalanceQueueWrap')
            ->assertDontSee('trxProviderRetryWrap')
            ->assertDontSee('trxAttemptHistoryWrap')
            ->assertDontSee('trxPriceDecisionWrap')
            ->assertSee('openIssuePopup');

        // DataTable JSON mengembalikan label kendala tepat untuk 3 kategori dan null untuk transaksi normal
        $rows = collect($this->actingAs($admin)->getJson(route('transactions.index'))->assertOk()->json('data'))
            ->keyBy('reference');
        $this->assertSame('price_hold', $rows['ALG-ISSUE-PRICE']['issue_category']);
        $this->assertSame('Margin < Rp50', $rows['ALG-ISSUE-PRICE']['issue_label']);
        $this->assertSame('waiting_balance', $rows['ALG-ISSUE-BAL']['issue_category']);
        $this->assertSame('Saldo Kurang', $rows['ALG-ISSUE-BAL']['issue_label']);
        $this->assertSame('provider_failure', $rows['ALG-ISSUE-PROV']['issue_category']);
        $this->assertSame('Gagal Provider', $rows['ALG-ISSUE-PROV']['issue_label']);
        $this->assertNull($rows['ALG-ISSUE-OK']['issue_category']);

        // Endpoint show() untuk popup dinamis mengembalikan data aktual (saldo live, kekurangan, profit, alasan)
        $this->actingAs($admin)
            ->getJson(route('transactions.show', $txBal))
            ->assertOk()
            ->assertJsonPath('data.issue_category', 'waiting_balance')
            ->assertJsonPath('data.recovery.status', VipTransaction::RECOVERY_WAITING_BALANCE)
            ->assertJsonPath('data.recovery.latest_balance', 12500)
            ->assertJsonPath('data.recovery.required_cost', 20000)
            ->assertJsonPath('data.recovery.shortfall', 7500);

        $this->actingAs($admin)
            ->getJson(route('transactions.show', $txPrice))
            ->assertOk()
            ->assertJsonPath('data.issue_category', 'price_hold')
            ->assertJsonPath('data.price_decision.net_profit', -300);

        $this->actingAs($admin)
            ->getJson(route('transactions.show', $txProv))
            ->assertOk()
            ->assertJsonPath('data.issue_category', 'provider_failure')
            ->assertJsonPath('data.retry.eligible', true);

        // Viewer tidak dapat mengeksekusi aksi edit (retry / price-decision)
        $viewerRetry = $this->actingAs($viewer)->postJson(route('transactions.retry', $txProv));
        $this->assertTrue(in_array($viewerRetry->getStatusCode(), [302, 403], true));
        $viewerPrice = $this->actingAs($viewer)->postJson(route('transactions.price-decision', $txPrice), ['action' => 'continue']);
        $this->assertTrue(in_array($viewerPrice->getStatusCode(), [302, 403], true));
    }

    public function test_previous_ambiguous_attempt_rechecks_same_ref_and_never_creates_duplicate_order(): void
    {
        $svc = $this->createService('ml_ambig', 20000, 20500);
        $refId = 'FVR-ALG-AMBIG-01';
        $tx = $this->createPaidTransaction($svc, [
            'reference'          => 'ALG-AMBIG-01',
            'provider_ref_id'    => $refId,
            'status'             => VipTransaction::STATUS_PENDING,
            'recovery_status'    => VipTransaction::RECOVERY_WAITING_BALANCE,
            'recovery_failed_at' => now()->subMinutes(10),
            'meta'               => [
                'duitku_actual_fee' => 150,
                'provider_request'  => [
                    'ref_id'         => $refId,
                    'buyer_sku_code' => 'ml_ambig',
                    'customer_no'    => '123456781234',
                    'max_price'      => 20450,
                ],
                'provider_dispatch' => [
                    'state' => VipTransaction::DISPATCH_AMBIGUOUS,
                    'at'    => now()->subMinutes(5)->toIso8601String(),
                ],
            ],
        ]);

        $sentRefs = [];
        Http::fake([
            '*/v1/cek-saldo' => Http::response(['data' => ['deposit' => 500000]], 200),
            '*/v1/transaction' => function ($req) use (&$sentRefs, $refId) {
                $sentRefs[] = $req->data()['ref_id'] ?? null;

                return Http::response([
                    'data' => [
                        'ref_id' => $refId,
                        'status' => 'Sukses',
                        'rc'     => '00',
                        'sn'     => 'SN-AMBIG-VERIFIED',
                        'price'  => 20000,
                    ],
                ], 200);
            },
        ]);

        $res = app(DigiflazzBalanceRecoveryService::class)->runAutoRecovery(DigiflazzBalanceCheck::TRIGGER_SCHEDULER);
        $tx->refresh();

        $this->assertSame([$refId], $sentRefs, 'Wajib memakai ref_id YANG SAMA untuk cek status, bukan membuat ref_id baru!');
        $this->assertSame(1, $res['recovered']);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $tx->status);
        $this->assertSame(VipTransaction::RECOVERY_RECOVERED, $tx->recovery_status);
        $this->assertDatabaseHas('digiflazz_recovery_logs', [
            'vip_transaction_id' => $tx->id,
            'event'              => 'already_succeeded',
        ]);
    }

    public function test_crash_recovery_heals_stale_recovering_rows_safely_without_duplicate_order(): void
    {
        $svc = $this->createService('ml_crash', 20000, 20500);

        // Kasus A: Crash sebelum request keluar (dispatch_state = balance, recovery_status = recovering > 5 menit)
        $txPreSendCrash = $this->createPaidTransaction($svc, [
            'reference'                => 'ALG-CRASH-PRE',
            'status'                   => VipTransaction::STATUS_PENDING,
            'recovery_status'          => VipTransaction::RECOVERY_RECOVERING,
            'recovery_attempts'        => 1,
            'recovery_failed_at'       => now()->subMinutes(15),
            'recovery_last_attempt_at' => now()->subMinutes(7),
            'meta'                     => [
                'duitku_actual_fee' => 150,
                'provider_dispatch' => ['state' => VipTransaction::DISPATCH_BALANCE, 'at' => now()->subMinutes(15)->toIso8601String()],
            ],
        ]);

        // Kasus B: Crash saat request mungkin sudah keluar (dispatch_state = sending, recovery_status = recovering > 5 menit)
        $sameRef = 'FVR-ALG-CRASH-SEND';
        $txMidSendCrash = $this->createPaidTransaction($svc, [
            'reference'                => 'ALG-CRASH-SEND',
            'provider_ref_id'          => $sameRef,
            'status'                   => VipTransaction::STATUS_PENDING,
            'recovery_status'          => VipTransaction::RECOVERY_RECOVERING,
            'recovery_attempts'        => 1,
            'recovery_failed_at'       => now()->subMinutes(15),
            'recovery_last_attempt_at' => now()->subMinutes(7),
            'meta'                     => [
                'duitku_actual_fee' => 150,
                'provider_request'  => ['ref_id' => $sameRef, 'buyer_sku_code' => 'ml_crash', 'customer_no' => '123456781234', 'max_price' => 20450],
                'provider_dispatch' => ['state' => VipTransaction::DISPATCH_SENDING, 'at' => now()->subMinutes(7)->toIso8601String()],
            ],
        ]);

        $sentRefs = [];
        Http::fake([
            '*/v1/cek-saldo' => Http::response(['data' => ['deposit' => 500000]], 200),
            '*/v1/price-list' => Http::response([
                'data' => [['buyer_sku_code' => 'ml_crash', 'price' => 20000, 'seller_name' => 'Gameland', 'buyer_product_status' => true, 'seller_product_status' => true]],
            ], 200),
            '*/v1/transaction' => function ($req) use (&$sentRefs) {
                $ref = $req->data()['ref_id'];
                $sentRefs[] = $ref;

                return Http::response([
                    'data' => ['ref_id' => $ref, 'status' => 'Sukses', 'rc' => '00', 'sn' => 'SN-' . $ref, 'price' => 20000],
                ], 200);
            },
        ]);

        app(DigiflazzBalanceRecoveryService::class)->runAutoRecovery(DigiflazzBalanceCheck::TRIGGER_SCHEDULER);

        $txPreSendCrash->refresh();
        $txMidSendCrash->refresh();

        $this->assertSame(VipTransaction::RECOVERY_RECOVERED, $txPreSendCrash->recovery_status);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $txPreSendCrash->status);
        $this->assertSame(VipTransaction::RECOVERY_RECOVERED, $txMidSendCrash->recovery_status);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $txMidSendCrash->status);
        $this->assertContains($sameRef, $sentRefs, 'Crash saat sending wajib cek status dengan ref_id YANG SAMA!');
        $this->assertDatabaseHas('digiflazz_recovery_logs', [
            'vip_transaction_id' => $txPreSendCrash->id,
            'event'              => 'crash_recovered_to_queue',
        ]);
    }

    public function test_busy_fulfill_lock_does_not_waste_retry_attempt_or_log_false_balance_error(): void
    {
        $svc = $this->createService('ml_busy', 20000, 20500);
        $tx = $this->createPaidTransaction($svc, ['reference' => 'ALG-LOCK-BUSY']);
        $tx->forceFill([
            'meta' => array_merge((array) $tx->meta, ['provider_dispatch' => ['state' => VipTransaction::DISPATCH_BALANCE, 'at' => now()->subMinutes(10)->toIso8601String()]]),
        ])->save();

        $recovery = app(DigiflazzBalanceRecoveryService::class);
        $recovery->recordWaitingForBalance($tx, 5000, 20000, '44', 'Saldo kurang');

        Http::fake([
            '*/v1/cek-saldo' => Http::response(['data' => ['deposit' => 500000]], 200),
            '*/v1/price-list' => Http::response([
                'data' => [['buyer_sku_code' => 'ml_busy', 'price' => 20000, 'seller_name' => 'Gameland', 'buyer_product_status' => true, 'seller_product_status' => true]],
            ], 200),
        ]);

        // Simulasikan kunci digi-fulfill:{id} sedang dipegang worker lain
        $fulfillLock = Cache::lock('digi-fulfill:' . $tx->id, 60);
        $this->assertTrue($fulfillLock->get());
        try {
            $res = $recovery->runAutoRecovery(DigiflazzBalanceCheck::TRIGGER_SCHEDULER);
        } finally {
            $fulfillLock->release();
        }

        $tx->refresh();
        $this->assertSame(1, $res['still_waiting']);
        $this->assertSame(VipTransaction::RECOVERY_WAITING_BALANCE, $tx->recovery_status);
        $this->assertSame(0, (int) $tx->recovery_attempts, 'Kunci sibuk tidak boleh menghanguskan jatah recovery_attempts!');
    }

    public function test_legacy_dispatch_balance_row_recovery_and_balance_insufficient_log_deduplication(): void
    {
        $svc = $this->createService('ml_leg', 20000, 20500);
        // Row legacy: dispatch_state = balance, recovery_status = null
        $tx = $this->createPaidTransaction($svc, [
            'reference'       => 'ALG-LEGACY-BAL',
            'recovery_status' => null,
            'meta'            => [
                'duitku_actual_fee' => 150,
                'provider_dispatch' => ['state' => VipTransaction::DISPATCH_BALANCE, 'at' => now()->subMinutes(10)->toIso8601String()],
            ],
        ]);

        Http::fake([
            '*/v1/cek-saldo' => Http::response(['data' => ['deposit' => 5000]], 200),
            '*/v1/price-list' => Http::response([
                'data' => [['buyer_sku_code' => 'ml_leg', 'price' => 20000, 'seller_name' => 'Gameland', 'buyer_product_status' => true, 'seller_product_status' => true]],
            ], 200),
        ]);

        $recovery = app(DigiflazzBalanceRecoveryService::class);
        $recovery->runAutoRecovery(DigiflazzBalanceCheck::TRIGGER_SCHEDULER);
        $recovery->runAutoRecovery(DigiflazzBalanceCheck::TRIGGER_SCHEDULER);

        $tx->refresh();
        $this->assertSame(VipTransaction::RECOVERY_WAITING_BALANCE, $tx->recovery_status);
        // Deduplikasi log: 2 siklus identik dalam 30 menit hanya menulis 1 baris balance_insufficient
        $this->assertSame(
            1,
            DigiflazzRecoveryLog::where('vip_transaction_id', $tx->id)->where('event', 'balance_insufficient')->count()
        );
    }

    public function test_needs_admin_review_price_hold_transitions_to_recovered_when_admin_approves_and_succeeds(): void
    {
        $admin = $this->createAdminUser(true);
        $svc = $this->createService('ml_appr', 20000, 20500);
        $tx = $this->createPaidTransaction($svc, ['reference' => 'ALG-APPR-REC']);
        $tx->forceFill([
            'meta' => array_merge((array) $tx->meta, ['provider_dispatch' => ['state' => VipTransaction::DISPATCH_BALANCE, 'at' => now()->subMinutes(10)->toIso8601String()]]),
        ])->save();

        $recovery = app(DigiflazzBalanceRecoveryService::class);
        $recovery->recordWaitingForBalance($tx, 5000, 20000, '44', 'Saldo kurang');

        Http::fake([
            '*/v1/cek-saldo' => Http::response(['data' => ['deposit' => 500000]], 200),
            '*/v1/price-list' => Http::response([
                'data' => [['buyer_sku_code' => 'ml_appr', 'price' => 20700, 'seller_name' => 'Gameland', 'buyer_product_status' => true, 'seller_product_status' => true]],
            ], 200),
            '*/v1/transaction' => Http::response([
                'data' => ['ref_id' => 'FVR-' . $tx->reference, 'status' => 'Sukses', 'rc' => '00', 'sn' => 'SN-APPR-OK', 'price' => 20700],
            ], 200),
        ]);

        // 1. Auto-recovery menahan karena harga naik (rugi -Rp200) -> needs_admin_review + DISPATCH_PRICE_HOLD
        $recovery->runAutoRecovery(DigiflazzBalanceCheck::TRIGGER_SCHEDULER);
        $tx->refresh();
        $this->assertSame(VipTransaction::RECOVERY_NEEDS_REVIEW, $tx->recovery_status);
        $this->assertTrue($tx->isAwaitingPriceDecision());

        // 2. Admin menyetujui LANJUTKAN dengan konfirmasi kerugian -> sukses & recovery_status otomatis jadi recovered!
        $this->actingAs($admin)
            ->postJson(route('transactions.price-decision', $tx), [
                'action'       => 'continue',
                'confirm_loss' => true,
            ])
            ->assertOk();

        $tx->refresh();
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $tx->status);
        $this->assertSame(VipTransaction::RECOVERY_RECOVERED, $tx->recovery_status);
        $this->assertNotNull($tx->recovered_at);
    }
}
