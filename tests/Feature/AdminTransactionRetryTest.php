<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\TransactionRefund;
use App\Models\User;
use App\Models\VipService;
use App\Models\VipTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminTransactionRetryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'digiflazz.mode' => 'development',
            'digiflazz.fulfillment_enabled' => true,
            'digiflazz.allow_production_transactions' => false,
            'digiflazz.ca_bundle' => null,
            'digiflazz.retry_sleep_ms' => 0,
            'digiflazz.credentials.development' => ['username' => 'devuser', 'api_key' => 'devkey'],
            'digiflazz.credentials.production' => ['username' => 'produser', 'api_key' => 'prodkey'],
            'vipayment.enabled' => false,
        ]);

        Cache::flush();
        Mail::fake();
    }

    private function createAdminUser(bool $canEdit = true): User
    {
        $roleId = DB::table('roles')->insertGetId([
            'name'       => $canEdit ? 'Super Admin Test' : 'Viewer Only Test',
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
            'name'     => $canEdit ? 'Admin Utama' : 'Admin Viewer',
            'email'    => $canEdit ? 'admin-retry@aligo.test' : 'viewer-retry@aligo.test',
            'password' => bcrypt('Secret123!'),
            'role_id'  => $roleId,
        ]);
    }

    private function createDigiflazzService(): VipService
    {
        $cat = ServiceCategory::firstOrCreate(
            ['kind' => 'prepaid', 'name' => 'TRI'],
            ['label' => 'Tri Data', 'sort_order' => 1, 'is_active' => true]
        );

        return VipService::create([
            'kind'                => 'prepaid',
            'provider'            => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $cat->id,
            'code'                => 'pre37097330',
            'category'            => 'TRI',
            'name'                => 'Tri Data 30 GB / 30 Hari',
            'price_basic'         => 60025,
            'price_premium'       => 60025,
            'price_special'       => 60025,
            'margin_type'         => 'flat',
            'margin_value'        => 1575,
            'status'              => 'available',
            'is_active'           => true,
        ]);
    }

    private function createFailedPaidTransaction(VipService $service, array $override = []): VipTransaction
    {
        $ref = $override['reference'] ?? 'ALG261231174121RETRYTEST';
        $providerRef = $override['provider_ref_id'] ?? ('FVR-' . $ref . '-R1');

        return VipTransaction::create(array_merge([
            'reference'        => $ref,
            'trx_id'           => $providerRef,
            'provider'         => VipService::PROVIDER_DIGIFLAZZ,
            'provider_ref_id'  => $providerRef,
            'provider_rc'      => '02',
            'provider_message' => 'Transaksi Gagal',
            'provider_sn'      => null,
            'kind'             => 'prepaid',
            'vip_service_id'   => $service->id,
            'service_code'     => $service->code,
            'service_name'     => $service->name,
            'target'           => '0895329049778',
            'quantity'         => 1,
            'cost_price'       => 60025,
            'sell_price'       => 61600,
            'payment_amount'   => 62035,
            'status'           => VipTransaction::STATUS_ERROR,
            'note'             => 'RC 02: Transaksi Gagal',
            'payment_status'   => VipTransaction::PAY_PAID,
            'refund_status'    => VipTransaction::REFUND_PENDING,
            'channel'          => VipTransaction::CHANNEL_WEB,
            'customer_name'    => 'Pelanggan Uji',
            'customer_email'   => 'pelanggan@aligo.test',
            'meta'             => [
                'provider_request' => [
                    'ref_id'         => $providerRef,
                    'buyer_sku_code' => $service->code,
                    'customer_no'    => '0895329049778',
                    'max_price'      => 60025,
                ],
                'provider_dispatch' => [
                    'state'    => VipTransaction::DISPATCH_ACCEPTED,
                    'at'       => now()->subMinutes(5)->toIso8601String(),
                    'attempts' => 2,
                    'rc'       => '02',
                ],
            ],
        ], $override));
    }

    public function test_admin_retry_failed_transaction_succeeds_with_new_unique_ref_and_archives_history(): void
    {
        $admin = $this->createAdminUser(true);
        $service = $this->createDigiflazzService();
        $tx = $this->createFailedPaidTransaction($service);

        Http::fake([
            '*' => function ($request) {
                $refId = (string) $request['ref_id'];

                // Cek status live -R1 mengonfirmasi Gagal Final
                if (str_ends_with($refId, '-R1')) {
                    return Http::response([
                        'data' => [
                            'ref_id'         => $refId,
                            'customer_no'    => $request['customer_no'],
                            'buyer_sku_code' => $request['buyer_sku_code'],
                            'message'        => 'Transaksi Gagal',
                            'status'         => 'Gagal',
                            'rc'             => '02',
                            'sn'             => '',
                            'price'          => 60025,
                        ],
                    ]);
                }

                // Attempt baru -R2 berhasil
                return Http::response([
                    'data' => [
                        'ref_id'           => $refId,
                        'customer_no'      => $request['customer_no'],
                        'buyer_sku_code'   => $request['buyer_sku_code'],
                        'message'          => 'Transaksi Sukses',
                        'status'           => 'Sukses',
                        'rc'               => '00',
                        'sn'               => 'SN-TRI-30GB-998877',
                        'price'            => 60025,
                        'buyer_last_saldo' => 141252,
                    ],
                ]);
            },
        ]);

        // Detail sebelum retry: tombol Kirim Ulang aktif dengan ref baru -R2
        $detailBefore = $this->actingAs($admin)->getJson(route('transactions.show', $tx));
        $detailBefore->assertOk()
            ->assertJsonPath('data.retry.eligible', true)
            ->assertJsonPath('data.retry.next_ref_id', 'FVR-ALG261231174121RETRYTEST-R2');

        // Eksekusi retry
        $response = $this->actingAs($admin)->postJson(route('transactions.retry', $tx));
        $response->assertOk()
            ->assertJsonPath('status', VipTransaction::STATUS_SUCCESS)
            ->assertJsonPath('provider_ref_id', 'FVR-ALG261231174121RETRYTEST-R2')
            ->assertJsonPath('provider_sn', 'SN-TRI-30GB-998877')
            ->assertJsonPath('retry.eligible', false);

        // Tidak membuat order/pembayaran baru
        $this->assertSame(1, VipTransaction::count());

        $tx->refresh();
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $tx->status);
        $this->assertSame(VipTransaction::PAY_PAID, $tx->payment_status);
        $this->assertSame(VipTransaction::REFUND_NONE, $tx->refund_status);
        $this->assertSame('FVR-ALG261231174121RETRYTEST-R2', $tx->provider_ref_id);
        $this->assertSame('SN-TRI-30GB-998877', $tx->provider_sn);

        $archived = (array) data_get($tx->meta, 'previous_provider_attempts', []);
        $this->assertCount(1, $archived);
        $this->assertSame('FVR-ALG261231174121RETRYTEST-R1', $archived[0]['provider_ref_id']);
        $this->assertSame('02', $archived[0]['provider_rc']);
        $this->assertSame($admin->id, $archived[0]['retried_by']);

        // Detail setelah retry: riwayat menampilkan 2 attempt (#1 -R1 gagal, #2 -R2 sukses)
        $detailAfter = $this->actingAs($admin)->getJson(route('transactions.show', $tx));
        $detailAfter->assertOk()
            ->assertJsonPath('data.retry.eligible', false)
            ->assertJsonCount(2, 'data.retry.attempts');

        Http::assertSentCount(2);
    }

    public function test_admin_retry_failed_transaction_records_failure_and_allows_next_unique_ref(): void
    {
        $admin = $this->createAdminUser(true);
        $service = $this->createDigiflazzService();
        $tx = $this->createFailedPaidTransaction($service);

        Http::fake([
            '*' => function ($request) {
                $refId = (string) $request['ref_id'];
                if (str_ends_with($refId, '-R1')) {
                    return Http::response([
                        'data' => [
                            'ref_id' => $refId, 'customer_no' => $request['customer_no'], 'buyer_sku_code' => $request['buyer_sku_code'],
                            'message' => 'Transaksi Gagal', 'status' => 'Gagal', 'rc' => '02', 'sn' => '', 'price' => 60025,
                        ],
                    ]);
                }

                return Http::response([
                    'data' => [
                        'ref_id' => $refId, 'customer_no' => $request['customer_no'], 'buyer_sku_code' => $request['buyer_sku_code'],
                        'message' => 'Timeout Dari Biller', 'status' => 'Gagal', 'rc' => '70', 'sn' => '', 'price' => 60025,
                    ],
                ]);
            },
        ]);

        $response = $this->actingAs($admin)->postJson(route('transactions.retry', $tx));
        $response->assertOk()
            ->assertJsonPath('status', VipTransaction::STATUS_ERROR)
            ->assertJsonPath('provider_ref_id', 'FVR-ALG261231174121RETRYTEST-R2')
            ->assertJsonPath('provider_rc', '70')
            ->assertJsonPath('retry.eligible', true)
            ->assertJsonPath('retry.next_ref_id', 'FVR-ALG261231174121RETRYTEST-R3');

        $tx->refresh();
        $this->assertSame(VipTransaction::STATUS_ERROR, $tx->status);
        $this->assertSame('70', $tx->provider_rc);
        $this->assertCount(1, (array) data_get($tx->meta, 'previous_provider_attempts', []));
    }

    public function test_admin_retry_returns_pending_keeps_processing_and_disables_retry(): void
    {
        $admin = $this->createAdminUser(true);
        $service = $this->createDigiflazzService();
        $tx = $this->createFailedPaidTransaction($service);

        Http::fake([
            '*' => function ($request) {
                $refId = (string) $request['ref_id'];
                if (str_ends_with($refId, '-R1')) {
                    return Http::response([
                        'data' => [
                            'ref_id' => $refId, 'customer_no' => $request['customer_no'], 'buyer_sku_code' => $request['buyer_sku_code'],
                            'message' => 'Transaksi Gagal', 'status' => 'Gagal', 'rc' => '02', 'sn' => '', 'price' => 60025,
                        ],
                    ]);
                }

                return Http::response([
                    'data' => [
                        'ref_id' => $refId, 'customer_no' => $request['customer_no'], 'buyer_sku_code' => $request['buyer_sku_code'],
                        'message' => 'Transaksi Pending', 'status' => 'Pending', 'rc' => '03', 'sn' => '', 'price' => 60025,
                    ],
                ]);
            },
        ]);

        $response = $this->actingAs($admin)->postJson(route('transactions.retry', $tx));
        $response->assertOk()
            ->assertJsonPath('status', VipTransaction::STATUS_PROCESSING)
            ->assertJsonPath('provider_ref_id', 'FVR-ALG261231174121RETRYTEST-R2')
            ->assertJsonPath('retry.eligible', false);

        $tx->refresh();
        $this->assertSame(VipTransaction::STATUS_PROCESSING, $tx->status);

        // Retry kedua saat status processing WAJIB ditolak (409) & tidak membuat ref baru (-R3)
        Http::assertSentCount(2);
        $second = $this->actingAs($admin)->postJson(route('transactions.retry', $tx));
        $second->assertStatus(409);
        $tx->refresh();
        $this->assertSame('FVR-ALG261231174121RETRYTEST-R2', $tx->provider_ref_id);
        Http::assertSentCount(2);
    }

    public function test_retry_is_blocked_when_previous_attempt_is_still_pending_or_success_at_digiflazz(): void
    {
        $admin = $this->createAdminUser(true);
        $service = $this->createDigiflazzService();

        // Kasus 1: Live check Digiflazz menyatakan -R1 masih Pending
        $txPending = $this->createFailedPaidTransaction($service, ['reference' => 'ALG-LIVE-PENDING']);
        Http::fake([
            '*' => fn ($req) => Http::response([
                'data' => [
                    'ref_id' => $req['ref_id'], 'customer_no' => $req['customer_no'], 'buyer_sku_code' => $req['buyer_sku_code'],
                    'message' => 'Transaksi Pending', 'status' => 'Pending', 'rc' => '03', 'sn' => '',
                ],
            ]),
        ]);

        $this->actingAs($admin)
            ->postJson(route('transactions.retry', $txPending))
            ->assertStatus(409);

        $txPending->refresh();
        $this->assertSame('FVR-ALG-LIVE-PENDING-R1', $txPending->provider_ref_id);
        Http::assertSentCount(1);

        // Kasus 2: Live check Digiflazz menyatakan -R1 ternyata sudah Sukses
        $txSuccess = $this->createFailedPaidTransaction($service, ['reference' => 'ALG-LIVE-SUCCESS']);
        Http::fake([
            '*' => fn ($req) => Http::response([
                'data' => [
                    'ref_id' => $req['ref_id'], 'customer_no' => $req['customer_no'], 'buyer_sku_code' => $req['buyer_sku_code'],
                    'message' => 'Transaksi Sukses', 'status' => 'Sukses', 'rc' => '00', 'sn' => 'SN-ALREADY-OK',
                ],
            ]),
        ]);

        $this->actingAs($admin)
            ->postJson(route('transactions.retry', $txSuccess))
            ->assertStatus(409);

        $txSuccess->refresh();
        $this->assertSame('FVR-ALG-LIVE-SUCCESS-R1', $txSuccess->provider_ref_id);
    }

    public function test_double_click_lock_prevents_concurrent_retry_dispatch(): void
    {
        $admin = $this->createAdminUser(true);
        $service = $this->createDigiflazzService();
        $tx = $this->createFailedPaidTransaction($service);

        Http::fake();

        // Simulasi double-click pada HTTP controller lock
        $controllerLock = Cache::lock('vip-retry:' . $tx->id, 30);
        $this->assertTrue($controllerLock->get());
        try {
            $this->actingAs($admin)
                ->postJson(route('transactions.retry', $tx))
                ->assertStatus(429);
        } finally {
            $controllerLock->release();
        }

        // Simulasi concurrency pada service-level lock
        $serviceLock = Cache::lock('digi-retry:' . $tx->id, 120);
        $this->assertTrue($serviceLock->get());
        try {
            $this->actingAs($admin)
                ->postJson(route('transactions.retry', $tx))
                ->assertStatus(409);
        } finally {
            $serviceLock->release();
        }

        Http::assertNothingSent();
    }

    public function test_guest_and_viewer_without_edit_permission_cannot_retry(): void
    {
        $viewer = $this->createAdminUser(false);
        $service = $this->createDigiflazzService();
        $tx = $this->createFailedPaidTransaction($service, ['reference' => 'ALG-GUARD-AUTH']);

        Http::fake();

        // Guest ditolak (401)
        $this->postJson(route('transactions.retry', $tx))->assertStatus(401);

        // User tanpa izin transactions,edit ditolak (403 untuk AJAX)
        $this->actingAs($viewer)
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->postJson(route('transactions.retry', $tx))
            ->assertStatus(403);

        Http::assertNothingSent();
    }

    public function test_unpaid_refunded_and_ambiguous_transactions_cannot_be_retried(): void
    {
        $admin = $this->createAdminUser(true);
        $service = $this->createDigiflazzService();

        Http::fake();

        // Transaksi belum dibayar (unpaid) ditolak (422)
        $txUnpaid = $this->createFailedPaidTransaction($service, [
            'reference'      => 'ALG-GUARD-UNPAID',
            'payment_status' => VipTransaction::PAY_UNPAID,
        ]);
        $this->actingAs($admin)
            ->postJson(route('transactions.retry', $txUnpaid))
            ->assertStatus(422);

        // Transaksi sudah refund ditolak (422)
        $txRefunded = $this->createFailedPaidTransaction($service, [
            'reference'     => 'ALG-GUARD-REFUNDED',
            'refund_status' => VipTransaction::REFUND_REFUNDED,
        ]);
        $this->actingAs($admin)
            ->postJson(route('transactions.retry', $txRefunded))
            ->assertStatus(422);

        // Transaksi dengan dispatch_state ambiguous ditolak (409)
        $txAmbiguous = $this->createFailedPaidTransaction($service, [
            'reference' => 'ALG-GUARD-AMBIGUOUS',
            'meta'      => [
                'provider_dispatch' => [
                    'state' => VipTransaction::DISPATCH_AMBIGUOUS,
                    'at'    => now()->toIso8601String(),
                ],
            ],
        ]);
        $this->actingAs($admin)
            ->postJson(route('transactions.retry', $txAmbiguous))
            ->assertStatus(409);

        Http::assertNothingSent();
    }

    public function test_refund_is_blocked_while_latest_retry_attempt_is_processing_or_ambiguous(): void
    {
        $admin = $this->createAdminUser(true);
        $service = $this->createDigiflazzService();
        $tx = $this->createFailedPaidTransaction($service, ['reference' => 'ALG-REFUND-GUARD']);

        TransactionRefund::create([
            'vip_transaction_id' => $tx->id,
            'idempotency_key'    => "refund:{$tx->id}:v1",
            'mode'               => TransactionRefund::MODE_MANUAL,
            'status'             => TransactionRefund::STATUS_PENDING,
            'amount'             => 62035,
            'reason'             => 'Gagal -R1',
            'actor_name'         => 'Sistem',
        ]);

        // Retry -R2 menghasilkan Pending (processing)
        Http::fake([
            '*' => function ($request) {
                $refId = (string) $request['ref_id'];
                if (str_ends_with($refId, '-R1')) {
                    return Http::response([
                        'data' => [
                            'ref_id' => $refId, 'customer_no' => $request['customer_no'], 'buyer_sku_code' => $request['buyer_sku_code'],
                            'message' => 'Transaksi Gagal', 'status' => 'Gagal', 'rc' => '02', 'sn' => '',
                        ],
                    ]);
                }

                return Http::response([
                    'data' => [
                        'ref_id' => $refId, 'customer_no' => $request['customer_no'], 'buyer_sku_code' => $request['buyer_sku_code'],
                        'message' => 'Transaksi Pending', 'status' => 'Pending', 'rc' => '03', 'sn' => '',
                    ],
                ]);
            },
        ]);

        $this->actingAs($admin)->postJson(route('transactions.retry', $tx))->assertOk();
        $tx->refresh();
        $this->assertSame(VipTransaction::STATUS_PROCESSING, $tx->status);

        // Refund manual WAJIB ditolak (409) saat attempt terbaru masih processing
        $this->actingAs($admin)
            ->postJson(route('transactions.refund', $tx), [
                'status' => VipTransaction::REFUND_REFUNDED,
                'amount' => 62035,
                'method' => 'DANA via WA',
                'reason' => 'Coba refund saat masih processing',
            ])
            ->assertStatus(409);

        $tx->refresh();
        $this->assertFalse($tx->isRefunded());

        // Refund manual juga WAJIB ditolak (409) saat dispatch_state ambiguous
        $txAmbiguous = $this->createFailedPaidTransaction($service, [
            'reference' => 'ALG-REFUND-AMBIG',
            'meta'      => [
                'provider_dispatch' => [
                    'state' => VipTransaction::DISPATCH_AMBIGUOUS,
                    'at'    => now()->toIso8601String(),
                ],
            ],
        ]);
        $this->actingAs($admin)
            ->postJson(route('transactions.refund', $txAmbiguous), [
                'status' => VipTransaction::REFUND_REFUNDED,
                'amount' => 62035,
                'method' => 'DANA via WA',
                'reason' => 'Coba refund saat ambiguous',
            ])
            ->assertStatus(409);
    }

    public function test_async_webhook_success_on_latest_retry_ref_cancels_pending_refund_and_ignores_stale_ref(): void
    {
        config(['digiflazz.webhook_secret' => 'wh-retry-secret']);

        $service = $this->createDigiflazzService();
        $tx = $this->createFailedPaidTransaction($service, [
            'reference'       => 'ALG-WH-RETRY',
            'status'          => VipTransaction::STATUS_PROCESSING,
            'trx_id'          => 'FVR-ALG-WH-RETRY-R2',
            'provider_ref_id' => 'FVR-ALG-WH-RETRY-R2',
            'provider_rc'     => '03',
            'provider_message'=> 'Transaksi Pending',
            'refund_status'   => VipTransaction::REFUND_PENDING,
            'meta'            => [
                'provider_request' => [
                    'ref_id'         => 'FVR-ALG-WH-RETRY-R2',
                    'buyer_sku_code' => $service->code,
                    'customer_no'    => '0895329049778',
                    'max_price'      => 60025,
                ],
                'provider_dispatch' => [
                    'state' => VipTransaction::DISPATCH_ACCEPTED,
                    'at'    => now()->toIso8601String(),
                    'rc'    => '03',
                ],
            ],
        ]);

        TransactionRefund::create([
            'vip_transaction_id' => $tx->id,
            'idempotency_key'    => "refund:{$tx->id}:v1",
            'mode'               => TransactionRefund::MODE_MANUAL,
            'status'             => TransactionRefund::STATUS_PENDING,
            'amount'             => 62035,
            'reason'             => 'Gagal -R1',
            'actor_name'         => 'Sistem',
        ]);

        // 1. Webhook terlambat untuk ref lama (-R1) harus diabaikan (tidak mengubah order -R2)
        $stalePayload = json_encode([
            'data' => [
                'ref_id'         => 'FVR-ALG-WH-RETRY-R1',
                'buyer_sku_code' => $service->code,
                'customer_no'    => '0895329049778',
                'status'         => 'Gagal',
                'rc'             => '02',
                'message'        => 'Transaksi Gagal',
                'sn'             => '',
            ],
        ], JSON_THROW_ON_ERROR);

        $this->call('POST', route('webhooks.digiflazz'), [], [], [], [
            'CONTENT_TYPE'         => 'application/json',
            'HTTP_X_HUB_SIGNATURE' => 'sha1=' . hash_hmac('sha1', $stalePayload, 'wh-retry-secret'),
        ], $stalePayload)->assertOk();

        $tx->refresh();
        $this->assertSame(VipTransaction::STATUS_PROCESSING, $tx->status);

        // 2. Webhook sukses untuk ref terbaru (-R2) mengubah order jadi success & membatalkan antrean pending refund
        $freshPayload = json_encode([
            'data' => [
                'ref_id'         => 'FVR-ALG-WH-RETRY-R2',
                'buyer_sku_code' => $service->code,
                'customer_no'    => '0895329049778',
                'status'         => 'Sukses',
                'rc'             => '00',
                'message'        => 'Transaksi Sukses',
                'sn'             => 'SN-WEBHOOK-R2-OK',
                'price'          => 60025,
            ],
        ], JSON_THROW_ON_ERROR);

        $this->call('POST', route('webhooks.digiflazz'), [], [], [], [
            'CONTENT_TYPE'         => 'application/json',
            'HTTP_X_HUB_SIGNATURE' => 'sha1=' . hash_hmac('sha1', $freshPayload, 'wh-retry-secret'),
        ], $freshPayload)->assertOk();

        $tx->refresh();
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $tx->status);
        $this->assertSame('SN-WEBHOOK-R2-OK', $tx->provider_sn);
        $this->assertSame(VipTransaction::REFUND_NONE, $tx->refund_status);
        $this->assertDatabaseMissing('transaction_refunds', [
            'vip_transaction_id' => $tx->id,
            'status'             => TransactionRefund::STATUS_PENDING,
        ]);
    }
}
