<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\TransactionController as ApiTransactionController;
use App\Jobs\SendTransactionalOrderMailJob;
use App\Mail\OrderInvoiceMail;
use App\Models\Affiliate;
use App\Models\AffiliateCommission;
use App\Models\Customer;
use App\Models\ManualTransferAccount;
use App\Models\Module;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\ServiceCategory;
use App\Models\SiteMaintenanceSetting;
use App\Models\User;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Models\Voucher;
use App\Models\VoucherRedemption;
use App\Services\Affiliate\AffiliateService;
use App\Services\Duitku\DuitkuClient;
use App\Services\Payment\OrderAttention;
use App\Services\Payment\PaymentService;
use App\Support\LeaderboardBoard;
use App\Support\TransactionalMailIdempotency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AuditRemediationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::preventStrayRequests();
    }

    private function createService(int $cost = 20000, int $sell = 25000): VipService
    {
        $cat = ServiceCategory::create([
            'kind' => VipService::KIND_GAME,
            'name' => 'Mobile Legends',
            'label' => 'Mobile Legends',
            'slug' => 'mobile-legends-'.uniqid(),
            'input_type' => 'game_id_zone',
            'is_active' => true,
        ]);

        return VipService::create([
            'service_category_id' => $cat->id,
            'kind' => VipService::KIND_GAME,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'code' => 'ML-'.strtoupper(uniqid()),
            'category' => 'Mobile Legends',
            'name' => '86 Diamonds',
            'price_basic' => $cost,
            'price_premium' => $cost,
            'price_special' => $cost,
            'margin_type' => 'flat',
            'margin_value' => $sell - $cost,
            'sell_price' => $sell,
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
        ]);
    }

    // =========================================================================
    // M-01: Strict RBAC least privilege
    // =========================================================================

    public function test_m01_customers_edit_cannot_manage_affiliates_and_seo_edit_cannot_toggle_maintenance(): void
    {
        $role = Role::create(['name' => 'CS & SEO Staff']);
        $customersMod = Module::firstOrCreate(['slug' => 'customers'], ['name' => 'Customers']);
        $seoMod = Module::firstOrCreate(['slug' => 'seo'], ['name' => 'SEO']);

        foreach ([$customersMod, $seoMod] as $mod) {
            RolePermission::create([
                'role_id' => $role->id,
                'module_id' => $mod->id,
                'can_view' => true,
                'can_create' => true,
                'can_edit' => true,
                'can_delete' => false,
            ]);
        }

        $staff = User::create([
            'name' => 'Staff Terbatas',
            'email' => 'staff.rbac@aligo.test',
            'password' => Hash::make('Password123!'),
            'role_id' => $role->id,
        ]);

        // Punya customers:edit -> tetap ditolak pada modul affiliates
        $this->actingAs($staff, 'web')
            ->put(route('affiliates.settings.update'), [
                'is_enabled' => 1,
                'commission_percent' => 10,
                'min_margin_rupiah' => 500,
                'clearance_hours' => 24,
                'min_withdrawal_rupiah' => 50000,
                'attribution_days' => 30,
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('error');

        // Punya seo:edit -> tetap ditolak pada modul maintenance
        $this->actingAs($staff, 'web')
            ->put(route('maintenance-settings.update'), [
                'checkout_enabled' => '0',
                'checkout_disabled_message' => 'Coba matikan',
                'full_maintenance_enabled' => '1',
                'full_maintenance_title' => 'Tutup',
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('error');

        $this->assertFalse(SiteMaintenanceSetting::current()->full_maintenance_enabled);

        // Tidak punya transactions:view -> kartu Total Pendapatan disembunyikan di /admin/dashboard
        $this->actingAs($staff, 'web')
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Total Pendapatan')
            ->assertSee('Total Customer');
    }

    // =========================================================================
    // M-02: Late Duitku callback with released voucher holds auto-fulfillment
    // =========================================================================

    public function test_m02_late_paid_callback_after_voucher_release_holds_fulfillment_and_flags_attention(): void
    {
        $service = $this->createService(20000, 25000);
        $voucher = Voucher::create([
            'code' => 'HEMAT2000',
            'type' => 'fixed',
            'value' => 2000,
            'min_transaction' => 10000,
            'quota' => 1,
            'is_active' => true,
        ]);

        $merchantOrderId = 'ALG-LATE-VOUCH-001-1';
        $trx = VipTransaction::create([
            'reference' => 'ALG-LATE-VOUCH-001',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'kind' => VipService::KIND_GAME,
            'vip_service_id' => $service->id,
            'service_code' => $service->code,
            'service_name' => $service->name,
            'target' => '12345678',
            'zone' => '1234',
            'quantity' => 1,
            'cost_price' => 20000,
            'sell_price' => 23000,
            'payment_amount' => 23000,
            'payment_gateway' => VipTransaction::GATEWAY_DUITKU,
            'payment_reference' => $merchantOrderId,
            'payment_status' => VipTransaction::PAY_EXPIRED,
            'status' => VipTransaction::STATUS_CANCELED,
            'customer_name' => 'Pembeli Voucher',
            'customer_email' => 'pembeli@gmail.com',
            'customer_phone' => '6281234567890',
        ]);

        VoucherRedemption::create([
            'voucher_id' => $voucher->id,
            'vip_transaction_id' => $trx->id,
            'email' => 'pembeli@gmail.com',
            'active_email_key' => null,
            'active_ip_key' => null,
            'original_amount' => 25000,
            'discount_amount' => 2000,
            'final_amount' => 23000,
            'redeemed_at' => now()->subHours(2),
            'released_at' => now()->subHour(),
            'release_reason' => 'expired',
        ]);

        config([
            'duitku.merchant_code' => 'D25083',
            'duitku.api_key' => 'duitku-test-key-secret',
            'duitku.signature_version' => '2',
            'duitku.callback_ips' => ['127.0.0.1'],
            'digiflazz.fulfillment_enabled' => true,
        ]);

        $mockDuitku = $this->mock(DuitkuClient::class);
        $mockDuitku->shouldReceive('isConfigured')->andReturn(true);
        $mockDuitku->shouldReceive('merchantCode')->andReturn('D25083');
        $mockDuitku->shouldReceive('verifyCallbackSignature')->andReturn(true);
        $mockDuitku->shouldReceive('transactionStatus')->with($merchantOrderId)->andReturn([
            'statusCode' => '00',
            'amount' => '23000',
            'reference' => 'DS-DUITKU-001',
        ]);

        $payments = app(PaymentService::class);
        $payload = [
            'merchantCode' => 'D25083',
            'amount' => '23000',
            'merchantOrderId' => $merchantOrderId,
            'reference' => 'DS-DUITKU-001',
            'paymentCode' => 'SP',
            'resultCode' => '00',
            'publisherOrderId' => 'PUB-001',
            'signature' => 'verified-by-mock',
        ];

        $payments->handleDuitkuCallback($payload);
        $trx->refresh();

        // Pembayaran dicatat lunas (uang nyata masuk), tetapi auto-fulfillment DITAHAN & ditandai attention.
        $this->assertSame(VipTransaction::PAY_PAID, $trx->payment_status);
        $this->assertNull($trx->trx_id);
        $this->assertSame(OrderAttention::LATE_PAYMENT_VOUCHER_RELEASED, data_get($trx->meta, 'attention.reason'));

        // Callback duplikat kedua tetap tidak boleh melepaskan auto-fulfillment.
        $payments->handleDuitkuCallback($payload);
        $trx->refresh();
        $this->assertNull($trx->trx_id);
    }

    // =========================================================================
    // M-03: Storefront CSP Enforce & nonced inline scripts
    // =========================================================================

    public function test_m03_storefront_enforces_strict_csp_with_nonce_while_admin_stays_report_only(): void
    {
        $home = $this->get('/')->assertOk();
        $csp = (string) $home->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src 'self' 'nonce-", $csp);
        $this->assertFalse($home->headers->has('Content-Security-Policy-Report-Only'));

        $h2h = $this->get('/h2h')->assertOk();
        $h2hCsp = (string) $h2h->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src 'self' 'nonce-", $h2hCsp);
        $this->assertDoesNotMatchRegularExpression('/<script>(?!\s*\{)/i', $h2h->getContent());

        // Customer dashboard mengizinkan Google Fonts Rubik pada CSP enforce
        $customer = Customer::create([
            'name' => 'Csp User',
            'username' => 'cspuser',
            'email' => 'csp@gmail.com',
            'phone' => '081234567891',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
        ]);
        $customer->forceFill(['email_verified_at' => now()])->save();

        $dash = $this->actingAs($customer, 'customer')->get(route('storefront.dashboard.index'))->assertOk();
        $dashCsp = (string) $dash->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('https://fonts.googleapis.com', $dashCsp);
        $this->assertStringContainsString('https://fonts.gstatic.com', $dashCsp);
        $this->assertDoesNotMatchRegularExpression('/<script>\s*\(function/i', $dash->getContent());
    }

    // =========================================================================
    // M-04: Referral click deduplication
    // =========================================================================

    public function test_m04_referral_clicks_are_deduplicated_by_cookie_and_ip_cache(): void
    {
        $owner = Customer::create([
            'name' => 'Affiliate Owner',
            'username' => 'affowner',
            'email' => 'affowner@gmail.com',
            'phone' => '081299998888',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
        ]);
        $owner->forceFill(['email_verified_at' => now()])->save();

        $aff = app(AffiliateService::class)->join($owner, true);

        // 3 hit berturut-turut dari IP sama (tanpa cookie sekalipun) -> hanya 1 increment
        for ($i = 0; $i < 3; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.50'])
                ->get('/?ref='.$aff->referral_code)
                ->assertOk();
        }
        $this->assertSame(1, $aff->fresh()->clicks_count);

        // Hit dari IP baru tetapi sudah membawa cookie ref yang sama -> tetap tidak increment
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.51'])
            ->withCookie(AffiliateService::COOKIE_NAME, $aff->referral_code)
            ->get('/?ref='.$aff->referral_code)
            ->assertOk();
        $this->assertSame(1, $aff->fresh()->clicks_count);

        // Hit dari IP baru tanpa cookie -> increment ke-2
        $this->defaultCookies = [];
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.52'])
            ->get('/?ref='.$aff->referral_code)
            ->assertOk();
        $this->assertSame(2, $aff->fresh()->clicks_count);
    }

    // =========================================================================
    // M-05: Range query (no DATE() wrapper) & activity_logs(created_at) index
    // =========================================================================

    public function test_m05_transaction_date_filter_uses_index_friendly_range_and_activity_logs_index_exists(): void
    {
        $query = VipTransaction::query()->filter([
            'from' => '2026-12-01',
            'to' => '2026-12-31',
        ]);

        $sql = strtolower($query->toSql());
        $this->assertStringNotContainsString('date(', $sql);
        $this->assertStringNotContainsString('strftime(', $sql);
        $this->assertStringContainsString('created_at', $sql);

        $indexNames = array_column(Schema::getIndexes('activity_logs'), 'name');
        $this->assertContains('idx_activity_logs_created_at', $indexNames);
    }

    // =========================================================================
    // M-06: Checkout transactional email is dispatched to queue cleanly
    // =========================================================================

    public function test_m06_checkout_queues_transactional_invoice_mail_on_non_sync_queue(): void
    {
        Queue::fake();
        config(['digiflazz.fulfillment_enabled' => true]);
        $service = $this->createService(18000, 20000);
        $account = ManualTransferAccount::create([
            'bank_name' => 'BCA',
            'account_number' => '1234567890',
            'account_holder' => 'PT ALIGO',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $res = $this->postJson('/checkout', [
            'service_id' => $service->id,
            'target' => '12345678',
            'zone' => '1234',
            'name' => 'Budi Queue',
            'email' => 'budiqueue@gmail.com',
            'phone' => '081374928154',
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel' => 'manual_transfer',
            'manual_transfer_account_id' => $account->id,
        ]);

        $res->assertCreated();
        Queue::assertPushed(SendTransactionalOrderMailJob::class, 1);

        // Eksekusi job secara langsung -> email terkirim tepat sekali & idempoten
        Mail::fake();
        $trx = VipTransaction::firstOrFail();
        (new SendTransactionalOrderMailJob($trx->id, TransactionalMailIdempotency::EVENT_ORDER_CREATED))->handle();
        (new SendTransactionalOrderMailJob($trx->id, TransactionalMailIdempotency::EVENT_ORDER_CREATED))->handle();
        Mail::assertSent(OrderInvoiceMail::class, 1);
    }

    // =========================================================================
    // L-01: CheckoutController::quote() calculates voucher discount accurately
    // =========================================================================

    public function test_l01_checkout_quote_applies_voucher_preview_discount_accurately(): void
    {
        $service = $this->createService(20000, 25000);
        $account = ManualTransferAccount::create([
            'bank_name' => 'BCA',
            'account_number' => '1234567890',
            'account_holder' => 'PT ALIGO',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        Voucher::create([
            'code' => 'QUOTETEST',
            'type' => 'fixed',
            'value' => 3000,
            'min_transaction' => 10000,
            'quota' => 10,
            'is_active' => true,
        ]);

        $res = $this->postJson('/checkout/quote', [
            'service_id' => $service->id,
            'quantity' => 1,
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel' => 'manual_transfer',
            'manual_transfer_account_id' => $account->id,
            'voucher_code' => 'QUOTETEST',
        ])->assertOk();

        $expectedSell = (int) $service->fresh()->sell_price; // ProgressivePricing: 20500
        $expectedDiscount = min(3000, max(0, $expectedSell - (int) $service->price_basic)); // dibatasi agar tidak di bawah modal
        $res->assertJsonPath('product_price', $expectedSell);
        $res->assertJsonPath('voucher_discount', $expectedDiscount);
        $res->assertJsonPath('subtotal', $expectedSell - $expectedDiscount);
    }

    // =========================================================================
    // L-02: Digiflazz Pasca webhook applies to matching postpaid transaction
    // =========================================================================

    public function test_l02_digiflazz_pasca_webhook_updates_matching_transaction_with_valid_signature(): void
    {
        config(['digiflazz.webhook_secret' => 'wh-secret-pasca-test']);

        $trx = VipTransaction::create([
            'reference' => 'ALG-PASCA-WH-01',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'provider_ref_id' => 'DF-PASCA-9001',
            'trx_id' => 'DF-PASCA-9001',
            'kind' => VipService::KIND_PREPAID,
            'service_code' => 'post816850',
            'service_name' => 'Tagihan Listrik PLN',
            'target' => '530000000001',
            'quantity' => 1,
            'cost_price' => 100000,
            'sell_price' => 102000,
            'payment_amount' => 102000,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_PROCESSING,
            'customer_name' => 'Pelanggan PLN',
            'customer_email' => 'pln@gmail.com',
            'customer_phone' => '6281234567890',
        ]);

        $body = json_encode([
            'data' => [
                'ref_id' => 'DF-PASCA-9001',
                'buyer_sku_code' => 'post816850',
                'customer_no' => '530000000001',
                'status' => 'Sukses',
                'rc' => '00',
                'sn' => 'PLN-REF-OK-12345',
            ],
        ], JSON_THROW_ON_ERROR);

        $sig = 'sha1='.hash_hmac('sha1', $body, 'wh-secret-pasca-test');

        $this->call(
            'POST',
            '/webhooks/digiflazz',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_USER_AGENT' => 'Digiflazz-Pasca-Hookshot',
                'HTTP_X_HUB_SIGNATURE' => $sig,
                'HTTP_X_DIGIFLAZZ_EVENT' => 'update',
            ],
            $body
        )->assertOk();

        $trx->refresh();
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $trx->status);
    }

    // =========================================================================
    // L-03: Api\TransactionController rejects empty contact / blank phone
    // =========================================================================

    public function test_l03_api_transaction_controller_rejects_empty_contact_and_blank_phone_idor(): void
    {
        $trx = VipTransaction::create([
            'reference' => 'ALG-NO-PHONE-01',
            'kind' => VipService::KIND_GAME,
            'service_code' => 'ML86',
            'service_name' => '86 Diamonds',
            'target' => '123456',
            'quantity' => 1,
            'cost_price' => 10000,
            'sell_price' => 12000,
            'payment_amount' => 12000,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_SUCCESS,
            'customer_email' => 'real@gmail.com',
            'customer_phone' => null,
        ]);

        $controller = new ApiTransactionController;
        $reqBlank = Request::create('/api/trx/ALG-NO-PHONE-01?contact=abc', 'GET');
        $this->assertSame(403, $controller->show($reqBlank, 'ALG-NO-PHONE-01')->getStatusCode());

        $reqValid = Request::create('/api/trx/ALG-NO-PHONE-01?contact=REAL@gmail.com', 'GET');
        $this->assertSame(200, $controller->show($reqValid, 'ALG-NO-PHONE-01')->getStatusCode());
    }

    // =========================================================================
    // H-05: Leaderboard single-query + cache, Affiliate batch balances, & Log pruning
    // =========================================================================

    public function test_h05_leaderboard_runs_one_query_cold_and_zero_queries_warm(): void
    {
        $service = $this->createService(15000, 20000);
        VipTransaction::create([
            'reference' => 'ALG-LB-PERF-1',
            'kind' => VipService::KIND_GAME,
            'vip_service_id' => $service->id,
            'service_code' => $service->code,
            'service_name' => $service->name,
            'target' => '123456',
            'quantity' => 1,
            'cost_price' => 15000,
            'sell_price' => 20000,
            'payment_amount' => 20000,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_SUCCESS,
            'customer_name' => 'Raka Pratama',
            'customer_email' => 'raka@gmail.com',
            'customer_phone' => '6281234567890',
        ]);

        Cache::flush();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $first = app(LeaderboardBoard::class)->periods();
        $coldQueries = array_filter(DB::getQueryLog(), fn (array $q) => str_contains($q['query'], 'vip_transactions'));
        $this->assertCount(1, $coldQueries, 'Leaderboard harus menjalankan tepat 1 query agregasi saat cache dingin.');

        DB::flushQueryLog();
        $second = app(LeaderboardBoard::class)->periods();
        $warmQueries = array_filter(DB::getQueryLog(), fn (array $q) => str_contains($q['query'], 'vip_transactions'));
        $this->assertCount(0, $warmQueries, 'Leaderboard harus 0 query saat cache hangat.');
        $this->assertSame($first, $second);
        DB::disableQueryLog();
    }

    public function test_h05_affiliate_batch_balances_eliminates_n_plus_one_and_matches_single_balances(): void
    {
        $service = app(AffiliateService::class);
        $affiliates = [];

        for ($i = 1; $i <= 8; $i++) {
            $cust = Customer::create([
                'name' => "Aff {$i}",
                'username' => "affbatch{$i}",
                'email' => "affbatch{$i}@gmail.com",
                'phone' => '08120000100'.$i,
                'password' => Hash::make('Password123!'),
                'is_active' => true,
            ]);
            $cust->forceFill(['email_verified_at' => now()])->save();
            $aff = $service->join($cust, true);
            $affiliates[] = $aff;

            $trx = VipTransaction::create([
                'reference' => "ALG-AFF-{$i}",
                'kind' => VipService::KIND_GAME,
                'service_code' => 'ML86',
                'service_name' => '86 Diamonds',
                'target' => '123456',
                'quantity' => 1,
                'cost_price' => 15000,
                'sell_price' => 25000,
                'payment_amount' => 25000,
                'payment_status' => VipTransaction::PAY_PAID,
                'status' => VipTransaction::STATUS_SUCCESS,
            ]);

            AffiliateCommission::create([
                'affiliate_id' => $aff->id,
                'vip_transaction_id' => $trx->id,
                'referred_customer_id' => $cust->id,
                'entry_type' => AffiliateCommission::ENTRY_CREDIT,
                'status' => AffiliateCommission::STATUS_AVAILABLE,
                'sell_price_snapshot' => 25000,
                'cost_price_snapshot' => 15000,
                'margin_snapshot' => 10000,
                'commission_percent_snapshot' => 20,
                'amount' => 1000 * $i,
            ]);
        }

        DB::enableQueryLog();
        DB::flushQueryLog();
        $batch = $service->balancesForMany(array_map(fn (Affiliate $a) => $a->id, $affiliates));
        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        // Hanya 3 query GROUP BY (bukan 8 * 7 = 56 query)
        $this->assertLessThanOrEqual(4, $queryCount);

        foreach ($affiliates as $aff) {
            $this->assertSame($service->balances($aff), $batch[$aff->id]);
        }
    }

    public function test_technical_log_pruning_preserves_financial_records_and_recent_logs(): void
    {
        $old = Carbon::now()->subDays(220);
        $recent = Carbon::now()->subDays(10);

        DB::table('activity_logs')->insert([
            ['activity' => 'OLD', 'description' => 'Lama', 'created_at' => $old, 'updated_at' => $old],
            ['activity' => 'NEW', 'description' => 'Baru', 'created_at' => $recent, 'updated_at' => $recent],
        ]);
        DB::table('catalog_sync_runs')->insert([
            ['provider' => 'digiflazz', 'mode' => 'apply', 'status' => 'ok', 'started_at' => $old, 'created_at' => $old, 'updated_at' => $old],
            ['provider' => 'digiflazz', 'mode' => 'apply', 'status' => 'ok', 'started_at' => $recent, 'created_at' => $recent, 'updated_at' => $recent],
        ]);

        VipTransaction::create([
            'reference' => 'ALG-FIN-OLD-1',
            'kind' => VipService::KIND_GAME,
            'service_code' => 'ML86',
            'service_name' => '86 Diamonds',
            'target' => '123456',
            'quantity' => 1,
            'cost_price' => 10000,
            'sell_price' => 12000,
            'payment_amount' => 12000,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_SUCCESS,
            'created_at' => $old,
            'updated_at' => $old,
        ]);

        // Dry-run tidak menghapus apa pun
        Artisan::call('ops:prune-technical-logs', ['--days' => 180, '--dry-run' => true]);
        $this->assertSame(2, DB::table('activity_logs')->count());
        $this->assertSame(2, DB::table('catalog_sync_runs')->count());

        // Apply menghapus hanya log teknis >180 hari, histori finansial utuh
        Artisan::call('ops:prune-technical-logs', ['--days' => 180]);
        $this->assertSame(1, DB::table('activity_logs')->count());
        $this->assertSame(1, DB::table('catalog_sync_runs')->count());
        $this->assertSame(1, DB::table('vip_transactions')->count());
    }
}
