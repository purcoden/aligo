<?php

namespace Tests\Feature\Payment;

use App\Models\Customer;
use App\Models\VipTransaction;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * Checkout end-to-end (POST /checkout): validasi, pembuatan tagihan Tripay,
 * dan kegagalannya. Yang dijaga: satu pesanan = satu transaksi, tidak ada
 * transaksi setengah jadi, tidak ada order ke provider sebelum lunas, dan
 * pelanggan tidak pernah melihat teks mentah gateway/exception.
 */
class CheckoutFlowTest extends TestCase
{
    use BuildsPaymentFixtures;

    private string $tripayCreate = 'ok';

    /** Jawaban pencarian tagihan lewat merchant_ref: found | absent | down. */
    private string $tripayLookup = 'absent';

    private int $createCalls = 0;
    private string $tripayDetailStatus = 'UNPAID';
    private ?string $lastMerchantRef = null;
    private int $lastAmount = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();

        Schema::create('service_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('slug')->nullable();
            $table->string('input_type')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_blocked_from_sale')->default(false);
            $table->timestamps();
        });

        Schema::create('payment_settings', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
        });

        Cache::flush();
        RateLimiter::clear('checkout-any-x');

        \DB::table('service_categories')->insert(['id' => 1, 'name' => 'Mobile Legends', 'slug' => 'ml', 'input_type' => 'game_id', 'is_active' => 1, 'is_blocked_from_sale' => 0]);
        \DB::table('vip_services')->updateOrInsert(['id' => 1], [
            'kind' => 'game', 'service_category_id' => 1, 'code' => 'ML5-S1', 'name' => '5 Diamonds',
            'sell_price' => 11000, 'price_basic' => 10000, 'status' => 'available', 'is_active' => 1,
        ]);

        $this->tripayCreate = 'ok';
        $this->tripayLookup = 'absent';
        $this->createCalls  = 0;
        $this->tripayDetailStatus = 'UNPAID';

        Http::fake(function (Request $request) {
            $url = $request->url();

            if (str_contains($url, 'merchant/transactions')) {
                return match ($this->tripayLookup) {
                    'down'  => throw new ConnectionException('cURL error 28: Operation timed out'),
                    'found' => Http::response(['success' => true, 'data' => [['reference' => 'T-CREATED-1', 'merchant_ref' => $this->lastMerchantRef, 'status' => 'UNPAID']]], 200),
                    default => Http::response(['success' => true, 'data' => []], 200),
                };
            }

            if (str_contains($url, 'transaction/detail')) {
                return Http::response(['success' => true, 'data' => [
                    'reference' => 'T-CREATED-1', 'merchant_ref' => $this->lastMerchantRef, 'amount' => $this->lastAmount, 'status' => $this->tripayDetailStatus, 'paid_at' => time(),
                    'qr_url' => 'https://tripay.test/qr.png', 'checkout_url' => 'https://tripay.test/pay/T-CREATED-1', 'expired_time' => time() + 3600,
                ]], 200);
            }

            if (str_contains($url, 'merchant/payment-channel')) {
                return Http::response(['success' => true, 'data' => [['code' => 'QRIS', 'active' => true]]], 200);
            }

            if (str_contains($url, 'transaction/create')) {
                $this->createCalls++;
                $this->lastMerchantRef = $request['merchant_ref'];
                $this->lastAmount      = (int) $request['amount'];

                return match ($this->tripayCreate) {
                    'timeout'  => throw new ConnectionException('cURL error 28: Operation timed out'),
                    'rejected' => Http::response(['success' => false, 'message' => 'Payment channel is not activated. Invalid amount for merchant T0001'], 200),
                    'http500'  => Http::response('<html>Internal Server Error</html>', 500),
                    default    => Http::response(['success' => true, 'data' => [
                        'reference' => 'T-CHECKOUT-1', 'qr_url' => 'https://tripay.test/qr.png', 'expired_time' => time() + 3600,
                        'checkout_url' => 'https://tripay.test/pay/T-CHECKOUT-1',
                    ]], 200),
                };
            }

            if (($request['type'] ?? null) === 'order') {
                $this->orderCalls++;

                return Http::response(['result' => true, 'data' => ['trxid' => 'TRX00001', 'status' => 'waiting', 'price' => 10000]], 200);
            }

            return Http::response(['result' => true, 'data' => []], 200);
        });
    }

    private function body(array $override = []): array
    {
        return array_merge([
            'service_id'      => 1,
            'target'          => '12345678',
            'name'            => 'Budi Contoh',
            'email'           => 'budi@example.test',
            'phone'           => '081234567890',
            'payment_group'   => 'qris',
            'payment_channel' => 'qris',
        ], $override);
    }

    private function providerOrderCalls(): int
    {
        return Http::recorded(fn (Request $r) => str_contains($r->url(), 'vip.test'))->count();
    }

    public function test_normal_checkout_creates_one_unpaid_transaction_and_never_touches_the_provider(): void
    {
        $response = $this->postJson('/checkout', $this->body());

        $response->assertStatus(201);
        $response->assertJsonStructure(['data' => ['reference', 'amount', 'fee', 'total', 'redirect_url']]);

        $this->assertSame(1, VipTransaction::count());
        $t = VipTransaction::first();

        $this->assertSame(VipTransaction::PAY_UNPAID, $t->payment_status);
        $this->assertSame(VipTransaction::STATUS_UNPAID, $t->status);
        $this->assertNull($t->trx_id);
        $this->assertSame($t->reference . '-1', $t->payment_reference);
        $this->assertSame('T-CHECKOUT-1', data_get($t->meta, 'tripay_reference'));
        $this->assertSame(0, $this->providerOrderCalls(), 'order ke provider hanya setelah pembayaran lunas');

        // Respons publik tidak memuat data internal.
        $raw = $response->getContent();
        foreach (['trx_id', 'cost_price', 'provider', 'ML5-S1', 'price_basic'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $raw);
        }
    }

    public function test_the_buyer_session_is_granted_access_to_its_own_order_only(): void
    {
        $response = $this->postJson('/checkout', $this->body());
        $reference = $response->json('data.reference');

        $this->assertArrayHasKey($reference, (array) session('fulfillment.granted'));
        $this->assertCount(1, (array) session('fulfillment.granted'));
    }

    public function test_validation_failure_creates_nothing_and_never_calls_the_gateway(): void
    {
        $response = $this->postJson('/checkout', $this->body(['email' => '']));

        $response->assertStatus(422);
        $this->assertSame(0, VipTransaction::count());
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'transaction/create'));
    }

    public function test_unknown_payment_method_is_rejected_safely(): void
    {
        $response = $this->postJson('/checkout', $this->body(['payment_channel' => 'tidak-ada']));

        $response->assertStatus(422);
        $this->assertSame(0, VipTransaction::count());
        $this->assertStringNotContainsString('Exception', $response->getContent());
    }

    public function test_concurrent_duplicate_submit_is_blocked_by_the_checkout_lock(): void
    {
        $phone = Customer::normalizePhone('081234567890');
        $lock  = Cache::lock('checkout:' . sha1($phone . '|1|12345678'), 45);
        $this->assertTrue($lock->get(), 'kunci diambil oleh permintaan pertama yang masih berjalan');

        $response = $this->postJson('/checkout', $this->body());

        $response->assertStatus(429);
        $this->assertSame(0, VipTransaction::count());
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'transaction/create'));

        $lock->release();
    }

    /** @return array<string, array{0: string}> */
    public static function gatewayFailures(): array
    {
        return ['ditolak gateway' => ['rejected'], 'timeout' => ['timeout'], 'HTTP 500' => ['http500']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('gatewayFailures')]
    public function test_gateway_failure_leaves_no_payable_order_and_shows_only_a_safe_indonesian_message(string $mode): void
    {
        $this->tripayCreate = $mode;

        $response = $this->postJson('/checkout', $this->body());

        $response->assertStatus(422);
        $this->assertSame(0, VipTransaction::count(), 'tidak ada pesanan menggantung yang tampak bisa dibayar');
        $this->assertSame(0, $this->providerOrderCalls());

        $message = (string) $response->json('message');
        $this->assertNotSame('', $message);
        $this->assertDoesNotMatchRegularExpression('~Tripay|Payment channel|Invalid amount|cURL|timed out|HTTP 5|Exception|SQLSTATE|T0001|merchant~i', $response->getContent());
        $this->assertMatchesRegularExpression('~\b(pembayaran|pesanan|layanan|metode|silakan)\b~i', $message, 'pesan berbahasa Indonesia');
    }

    public function test_retry_after_a_gateway_failure_succeeds_with_a_single_transaction(): void
    {
        $this->tripayCreate = 'timeout';
        $this->postJson('/checkout', $this->body())->assertStatus(422);
        $this->assertSame(0, VipTransaction::count());

        $this->tripayCreate = 'ok';
        $this->postJson('/checkout', $this->body())->assertStatus(201);

        $this->assertSame(1, VipTransaction::count());
    }

    // ---- idempotency --------------------------------------------------------------

    private const KEY = 'k1a2b3c4d5e6f7a8b9c0d1e2f3a4b5c6';

    public function test_identical_request_after_the_first_finished_returns_the_same_order(): void
    {
        $first = $this->postJson('/checkout', $this->body(['idempotency_key' => self::KEY]));
        $first->assertStatus(201);

        $second = $this->postJson('/checkout', $this->body(['idempotency_key' => self::KEY]));
        $second->assertStatus(200);

        $this->assertSame($first->json('data.reference'), $second->json('data.reference'));
        $this->assertSame(1, VipTransaction::count());
        $this->assertSame(1, $this->createCalls, 'tidak ada tagihan Tripay kedua');
    }

    public function test_a_different_key_or_no_key_still_creates_a_new_order(): void
    {
        $this->postJson('/checkout', $this->body(['idempotency_key' => self::KEY]))->assertStatus(201);
        $this->postJson('/checkout', $this->body(['idempotency_key' => 'z9y8x7w6v5u4t3s2r1q0p9o8n7m6l5k4']))->assertStatus(201);
        $this->assertSame(2, VipTransaction::count());

        // Tanpa kunci (klien lama): perilaku lama, dilindungi kunci klik-ganda saja.
        $this->postJson('/checkout', $this->body())->assertStatus(201);
        $this->assertSame(3, VipTransaction::count());
    }

    public function test_the_same_key_with_different_content_never_returns_or_touches_another_order(): void
    {
        $first = $this->postJson('/checkout', $this->body(['idempotency_key' => self::KEY]));
        $first->assertStatus(201);

        $other = $this->postJson('/checkout', $this->body(['idempotency_key' => self::KEY, 'target' => '99999999']));

        $other->assertStatus(422);
        $this->assertStringNotContainsString($first->json('data.reference'), $other->getContent());
        $this->assertSame(1, VipTransaction::count());
        $this->assertSame('12345678', VipTransaction::first()->target);
        $this->assertSame(1, $this->createCalls);

        // Pemilik kontak lain juga tidak bisa memakai kunci itu.
        $stranger = $this->postJson('/checkout', $this->body(['idempotency_key' => self::KEY, 'email' => 'lain@example.test']));
        $stranger->assertStatus(422);
        $this->assertSame(1, VipTransaction::count());
    }

    public function test_concurrent_identical_requests_create_only_one_order(): void
    {
        // Permintaan pertama masih memegang kunci idempotency.
        $lock = Cache::lock('checkout-key:' . hash('sha256', 'checkout|' . self::KEY), 45);
        $this->assertTrue($lock->get());

        $this->postJson('/checkout', $this->body(['idempotency_key' => self::KEY]))->assertStatus(429);
        $this->assertSame(0, VipTransaction::count());
        $this->assertSame(0, $this->createCalls);

        $lock->release();
        $this->postJson('/checkout', $this->body(['idempotency_key' => self::KEY]))->assertStatus(201);
        $this->assertSame(1, VipTransaction::count());
    }

    public function test_a_half_created_order_is_never_replayed_as_ready(): void
    {
        $fingerprint = 'apapun';

        VipTransaction::create([
            'reference' => 'ALGHALF', 'kind' => 'game', 'vip_service_id' => 1, 'service_code' => 'ML5-S1', 'service_name' => '5 Diamonds',
            'target' => '12345678', 'quantity' => 1, 'cost_price' => 10000, 'sell_price' => 11000, 'status' => VipTransaction::STATUS_UNPAID,
            'payment_status' => VipTransaction::PAY_UNPAID, 'channel' => VipTransaction::CHANNEL_WEB,
            'checkout_key' => hash('sha256', 'checkout|' . self::KEY),
            'meta' => ['checkout_fp' => $fingerprint],
        ]);

        $this->postJson('/checkout', $this->body(['idempotency_key' => self::KEY]))->assertStatus(422);
    }

    public function test_an_old_or_dead_order_frees_the_key_so_the_customer_can_order_again(): void
    {
        $this->postJson('/checkout', $this->body(['idempotency_key' => self::KEY]))->assertStatus(201);
        VipTransaction::query()->update(['created_at' => now()->subMinutes(30)]);

        $this->postJson('/checkout', $this->body(['idempotency_key' => self::KEY]))->assertStatus(201);
        $this->assertSame(2, VipTransaction::count());
        $this->assertSame(1, VipTransaction::whereNotNull('checkout_key')->count());

        // Pesanan yang sudah kedaluwarsa juga tidak menahan kunci.
        VipTransaction::whereNotNull('checkout_key')->update(['payment_status' => VipTransaction::PAY_EXPIRED, 'status' => VipTransaction::STATUS_CANCELED]);
        $this->postJson('/checkout', $this->body(['idempotency_key' => self::KEY]))->assertStatus(201);
        $this->assertSame(3, VipTransaction::count());
    }

    public function test_an_invalid_key_format_is_rejected_without_creating_anything(): void
    {
        $this->postJson('/checkout', $this->body(['idempotency_key' => 'pendek']))->assertStatus(422);
        $this->assertSame(0, VipTransaction::count());
    }

    // ---- Tripay create timeout ------------------------------------------------------

    public function test_timeout_where_the_invoice_was_actually_created_is_adopted_and_still_payable(): void
    {
        $this->tripayCreate = 'timeout';
        $this->tripayLookup = 'found';

        $response = $this->postJson('/checkout', $this->body(['idempotency_key' => self::KEY]));

        $response->assertStatus(201);
        $t = VipTransaction::first();
        $this->assertSame(1, VipTransaction::count());
        $this->assertSame(1, $this->createCalls, 'tidak ada tagihan kedua');
        $this->assertSame('T-CREATED-1', data_get($t->meta, 'tripay_reference'));
        $this->assertNull(data_get($t->meta, 'gateway_create_pending'));
        $this->assertSame(VipTransaction::PAY_UNPAID, $t->payment_status);
        $this->assertNull($t->trx_id);
        $this->assertSame(0, $this->providerOrderCalls());
    }

    public function test_timeout_confirmed_absent_leaves_nothing_and_a_retry_creates_exactly_one(): void
    {
        $this->tripayCreate = 'timeout';
        $this->tripayLookup = 'absent';

        $response = $this->postJson('/checkout', $this->body(['idempotency_key' => self::KEY]));

        $response->assertStatus(422);
        $this->assertSame('Pembayaran belum dapat disiapkan. Silakan coba lagi.', $response->json('message'));
        $this->assertSame(0, VipTransaction::count());

        $this->tripayCreate = 'ok';
        $this->postJson('/checkout', $this->body(['idempotency_key' => self::KEY]))->assertStatus(201);
        $this->assertSame(1, VipTransaction::count());
        $this->assertSame(2, $this->createCalls, 'dua percobaan create terpisah, hanya satu yang berhasil');
    }

    public function test_http_500_is_treated_as_uncertain_not_as_a_rejection(): void
    {
        $this->tripayCreate = 'http500';
        $this->tripayLookup = 'found';

        $this->postJson('/checkout', $this->body())->assertStatus(201);

        $this->assertSame(1, VipTransaction::count());
        $this->assertSame(1, $this->createCalls);
    }

    public function test_unverifiable_timeout_holds_the_order_and_never_creates_a_second_invoice(): void
    {
        $this->tripayCreate = 'timeout';
        $this->tripayLookup = 'down';

        $response = $this->postJson('/checkout', $this->body(['idempotency_key' => self::KEY]));

        $response->assertStatus(422);
        $this->assertSame('Pembayaran belum dapat disiapkan. Silakan coba lagi.', $response->json('message'));
        $this->assertDoesNotMatchRegularExpression('~Tripay|cURL|timed out|Exception|HTTP~i', $response->getContent());

        $t = VipTransaction::first();
        $this->assertSame(1, VipTransaction::count(), 'pesanan ditahan, tidak dihapus');
        $this->assertNotNull(data_get($t->meta, 'gateway_create_pending'));
        $this->assertSame(VipTransaction::PAY_UNPAID, $t->payment_status);
        $this->assertNull($t->trx_id);
        $this->assertSame(0, $this->providerOrderCalls(), 'tidak ada fulfillment');

        // Retry sementara Tripay masih tak terjangkau: tetap tanpa tagihan kedua.
        $this->postJson('/checkout', $this->body(['idempotency_key' => self::KEY]))->assertStatus(422);
        $this->assertSame(1, $this->createCalls);
        $this->assertSame(1, VipTransaction::count());

        // Tripay pulih dan ternyata tagihannya ada: retry memakai pesanan yang sama.
        $this->tripayLookup = 'found';
        $retry = $this->postJson('/checkout', $this->body(['idempotency_key' => self::KEY]));
        $retry->assertStatus(200);
        $this->assertSame($t->reference, $retry->json('data.reference'));
        $this->assertSame(1, $this->createCalls);
        $this->assertSame('T-CREATED-1', data_get($t->fresh()->meta, 'tripay_reference'));
        $this->assertNull(data_get($t->fresh()->meta, 'gateway_create_pending'));
    }

    public function test_reconcile_adopts_a_held_order_whose_invoice_exists(): void
    {
        $this->tripayCreate = 'timeout';
        $this->tripayLookup = 'down';
        $this->postJson('/checkout', $this->body())->assertStatus(422);

        $this->tripayLookup = 'found';
        $this->artisan('tripay:reconcile')->assertSuccessful();

        $t = VipTransaction::first();
        $this->assertSame('T-CREATED-1', data_get($t->meta, 'tripay_reference'));
        $this->assertNull(data_get($t->meta, 'gateway_create_pending'));
        $this->assertSame(VipTransaction::PAY_UNPAID, $t->payment_status);
        $this->assertSame(1, $this->createCalls);
        $this->assertSame(0, $this->providerOrderCalls());
    }

    public function test_reconcile_closes_a_held_order_when_tripay_confirms_no_invoice(): void
    {
        $this->tripayCreate = 'timeout';
        $this->tripayLookup = 'down';
        $this->postJson('/checkout', $this->body(['idempotency_key' => self::KEY]))->assertStatus(422);

        $this->tripayLookup = 'absent';
        $this->artisan('tripay:reconcile')->assertSuccessful();

        $t = VipTransaction::first();
        $this->assertSame(VipTransaction::STATUS_CANCELED, $t->status);
        $this->assertSame(VipTransaction::PAY_EXPIRED, $t->payment_status);
        $this->assertNull($t->checkout_key, 'kunci dilepas supaya pelanggan bisa memesan lagi');
        $this->assertNull(data_get($t->meta, 'gateway_create_pending'));
        $this->assertSame(0, $this->providerOrderCalls());

        $this->tripayCreate = 'ok';
        $this->postJson('/checkout', $this->body(['idempotency_key' => self::KEY]))->assertStatus(201);
        $this->assertSame(2, VipTransaction::count());
    }

    public function test_a_late_paid_callback_for_a_held_order_still_settles_it_exactly_once(): void
    {
        $this->tripayCreate = 'timeout';
        $this->tripayLookup = 'down';
        $this->postJson('/checkout', $this->body())->assertStatus(422);
        $t = VipTransaction::first();

        $this->tripayLookup       = 'found';
        $this->tripayDetailStatus = 'PAID';

        $raw  = json_encode([
            'reference' => 'T-CREATED-1', 'merchant_ref' => $t->payment_reference, 'payment_method_code' => 'QRIS',
            'total_amount' => (int) $t->payment_amount, 'status' => 'PAID', 'paid_at' => time(),
        ]);
        $send = fn () => $this->call('POST', '/webhooks/tripay', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_CALLBACK_SIGNATURE' => hash_hmac('sha256', $raw, 'tp-private'), 'HTTP_X_CALLBACK_EVENT' => 'payment_status',
        ], $raw);

        $send()->assertOk();
        $send()->assertOk();

        $this->assertSame(VipTransaction::PAY_PAID, $t->fresh()->payment_status);
        $this->assertSame(1, $this->orderCalls);
    }
    // ---- tagihan terbentuk tetapi database gagal ----------------------------------

    public function test_a_transient_db_failure_after_the_invoice_exists_is_retried_and_checkout_still_succeeds(): void
    {
        $failures = 1;
        VipTransaction::updating(function (VipTransaction $t) use (&$failures) {
            if ($failures > 0 && $t->isDirty('payment_reference')) {
                $failures--;

                throw new \RuntimeException('SQLSTATE[40001]: deadlock');
            }
        });

        $this->postJson('/checkout', $this->body())->assertStatus(201);

        $t = VipTransaction::first();
        $this->assertSame(1, VipTransaction::count());
        $this->assertSame(1, $this->createCalls);
        $this->assertNotEmpty($t->payment_reference);
        $this->assertNull(data_get($t->meta, 'gateway_create_pending'));
    }

    public function test_a_persistent_db_failure_after_the_invoice_exists_holds_the_order_instead_of_deleting_it(): void
    {
        // Dua update penuh gagal; update minimal bertanda "create pending" berhasil.
        $failures = 2;
        VipTransaction::updating(function (VipTransaction $t) use (&$failures) {
            if ($failures > 0 && $t->isDirty('payment_reference')) {
                $failures--;

                throw new \RuntimeException('SQLSTATE[HY000]: connection lost');
            }
        });

        $response = $this->postJson('/checkout', $this->body());

        $response->assertStatus(422);
        $this->assertSame('Pembayaran belum dapat disiapkan. Silakan coba lagi.', $response->json('message'));
        $this->assertDoesNotMatchRegularExpression('~SQLSTATE|connection lost|Tripay~i', $response->getContent());

        $t = VipTransaction::first();
        $this->assertNotNull($t, 'pesanan tidak boleh dihapus: tagihan Tripay sudah terbentuk');
        $this->assertSame(1, $this->createCalls);
        $this->assertNotEmpty($t->payment_reference, 'callback harus bisa menemukan pesanan lewat payment_reference');
        $this->assertNotNull(data_get($t->meta, 'gateway_create_pending'));
        $this->assertNull($t->trx_id);
        $this->assertSame(0, $this->providerOrderCalls());
    }

    // ---- jatah percobaan ----------------------------------------------------------

    public function test_failed_checkouts_do_not_use_up_the_contact_attempt_limit(): void
    {
        $this->tripayCreate = 'rejected';

        // Batas per kontak + IP adalah 6 per 10 menit; kegagalan di sisi gateway tidak dihitung.
        for ($i = 0; $i < 8; $i++) {
            $this->postJson('/checkout', $this->body())->assertStatus(422);
        }

        $this->assertSame(0, VipTransaction::count());

        $this->tripayCreate = 'ok';
        $this->postJson('/checkout', $this->body())->assertStatus(201);
    }

    public function test_successful_checkouts_still_count_against_the_contact_attempt_limit(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/checkout', $this->body(['target' => (string) (12345670 + $i)]))->assertStatus(201);
        }

        $this->postJson('/checkout', $this->body(['target' => '99999999']))->assertStatus(429);
    }
}
