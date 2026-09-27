<?php

namespace Tests\Feature;

use App\Models\VipTransaction;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * Bucket rate-limit harus terpisah per endpoint.
 *
 * Tanpa parameter prefix ketiga pada `throttle:max,menit,prefix:`, key limiter
 * Laravel hanya `domain|ip` (ThrottleRequests::resolveRequestSignature), jadi
 * SEMUA route berthrottle berbagi satu bucket per IP: polling status pembayaran
 * ikut menghabiskan kuota login/reset password dan memicu 429 palsu.
 *
 * Middleware throttle mencatat hit SEBELUM route model binding, jadi reference
 * dummy (404) cukup untuk MENGHABISKAN bucket. Tapi endpoint yang dipakai
 * sebagai TARGET assertion harus transaksi nyata, kalau tidak 404-nya membuat
 * test lolos tanpa benar-benar menguji limiter (lihat assertNotThrottled()).
 */
class RateLimitBucketIsolationTest extends TestCase
{
    use BuildsPaymentFixtures;

    /** Batas route payment-status: throttle:120,1. */
    private const PAYMENT_STATUS_LIMIT = 120;

    private const DUMMY_REFERENCE = 'ALGDUMMY0001';

    /** PNG 1x1 valid, supaya unduh QRIS benar-benar berhasil (bukan 404/502). */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private VipTransaction $transaction;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();
        Cache::flush();
        config(['app.debug' => false]);

        Http::fake(['qr.example.com/*' => Http::response(base64_decode(self::PNG), 200, ['Content-Type' => 'image/png'])]);

        $this->transaction = $this->paidTransaction([
            'payment_status' => VipTransaction::PAY_UNPAID,
            'payment_group'  => VipTransaction::GROUP_QRIS,
            'meta'           => ['qr_code_url' => 'https://qr.example.com/abc'],
        ]);
    }

    private function pollStatus(int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->getJson('/pembayaran/' . self::DUMMY_REFERENCE . '/status');
        }
    }

    /**
     * 429 tidak boleh muncul — dan endpointnya harus benar-benar ada, supaya
     * test tidak lolos diam-diam karena URL-nya 404 setelah route di-rename.
     */
    private function assertNotThrottled(TestResponse $response, string $message): void
    {
        $this->assertNotSame(404, $response->status(), 'Endpoint tidak ditemukan; test ini jadi tidak bermakna.');
        $this->assertNotSame(429, $response->status(), $message);
    }

    // ------------------------------------------------------------------
    // Guard regresi: setiap throttle wajib punya prefix bucket sendiri
    // ------------------------------------------------------------------

    public function test_every_throttled_route_declares_its_own_bucket_prefix(): void
    {
        $bare = [];
        $owners = [];

        foreach (Route::getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (! is_string($middleware) || ! str_starts_with($middleware, 'throttle:')) {
                    continue;
                }

                $params = explode(',', substr($middleware, strlen('throttle:')));
                $label = $route->methods()[0] . ' ' . $route->uri();

                // `throttle:nama` (named limiter) punya key sendiri di RateLimiter::for().
                if (count($params) === 1 && ! is_numeric($params[0])) {
                    continue;
                }

                if (count($params) < 3 || trim($params[2]) === '') {
                    $bare[] = $label . ' -> ' . $middleware;
                    continue;
                }

                $owners[trim($params[2])][$label] = true;
            }
        }

        $this->assertSame(
            [],
            $bare,
            'Route ini memakai throttle tanpa prefix bucket, jadi berbagi satu bucket per IP dengan route lain: '
                . implode('; ', $bare)
        );

        $shared = array_map(
            fn (array $routes) => array_keys($routes),
            array_filter($owners, fn (array $routes) => count($routes) > 1)
        );

        $this->assertSame(
            [],
            $shared,
            'Prefix bucket dipakai oleh lebih dari satu endpoint: ' . json_encode($shared)
        );
    }

    // ------------------------------------------------------------------
    // A & B — polling tidak memakan bucket reset password / login
    // ------------------------------------------------------------------

    public function test_payment_polling_does_not_consume_the_password_reset_bucket(): void
    {
        // Batas /admin/forgot-password hanya 5/menit; 10 polling jauh melewatinya.
        $this->pollStatus(10);

        $response = $this->post('/admin/forgot-password', ['email' => 'admin@aligo.test']);

        $this->assertNotThrottled($response, 'Reset password ter-throttle oleh polling pembayaran.');
    }

    public function test_payment_polling_does_not_consume_the_storefront_login_bucket(): void
    {
        // Batas /masuk 15/menit.
        $this->pollStatus(20);

        $response = $this->post('/masuk', ['login' => 'nobody@aligo.test', 'password' => 'salah-sekali']);

        $this->assertNotThrottled($response, 'Login storefront ter-throttle oleh polling pembayaran.');
    }

    public function test_payment_polling_does_not_consume_the_admin_login_bucket(): void
    {
        // Batas /admin/login 10/menit.
        $this->pollStatus(15);

        $response = $this->post('/admin/login', ['email' => 'nobody@aligo.test', 'password' => 'salah-sekali']);

        $this->assertNotThrottled($response, 'Login admin ter-throttle oleh polling pembayaran.');
    }

    // ------------------------------------------------------------------
    // C, D, E — checkout / QRIS / invoice lookup independen
    // ------------------------------------------------------------------

    public function test_exhausting_payment_status_does_not_block_checkout(): void
    {
        $this->pollStatus(self::PAYMENT_STATUS_LIMIT + 1);

        $response = $this->postJson('/checkout', []);

        $this->assertNotThrottled($response, 'Checkout ter-throttle oleh polling pembayaran.');
    }

    public function test_exhausting_payment_status_does_not_block_qris_download(): void
    {
        $this->pollStatus(self::PAYMENT_STATUS_LIMIT + 1);

        $response = $this->get('/pembayaran/' . $this->transaction->reference . '/qris');

        $this->assertNotThrottled($response, 'Unduh QRIS ter-throttle oleh polling pembayaran.');
    }

    public function test_exhausting_qris_download_does_not_block_payment_status(): void
    {
        // Batas qris 20/menit.
        for ($i = 0; $i < 21; $i++) {
            $this->get('/pembayaran/' . self::DUMMY_REFERENCE . '/qris');
        }

        $response = $this->getJson('/pembayaran/' . $this->transaction->reference . '/status');

        $this->assertNotThrottled($response, 'Polling pembayaran ter-throttle oleh unduh QRIS.');
    }

    public function test_exhausting_checkout_does_not_block_invoice_lookup(): void
    {
        // Batas /checkout 20/menit.
        for ($i = 0; $i < 21; $i++) {
            $this->postJson('/checkout', []);
        }

        $response = $this->get('/invoices/cari?reference=' . self::DUMMY_REFERENCE);

        $this->assertNotThrottled($response, 'Cek transaksi ter-throttle oleh checkout.');
    }

    // ------------------------------------------------------------------
    // Webhook provider tetap bisa masuk walau traffic pelanggan padat
    // ------------------------------------------------------------------

    public function test_customer_traffic_does_not_block_provider_webhooks(): void
    {
        $this->pollStatus(self::PAYMENT_STATUS_LIMIT + 1);

        // Signature sengaja salah: yang diuji hanya bahwa request TIDAK ditolak
        // oleh limiter sebelum sampai ke verifikasi signature.
        $tripay = $this->postJson('/webhooks/tripay', []);
        $vipayment = $this->postJson('/webhooks/vipayment', []);

        $this->assertNotThrottled($tripay, 'Webhook Tripay ter-throttle oleh traffic pelanggan.');
        $this->assertNotThrottled($vipayment, 'Webhook VIPayment ter-throttle oleh traffic pelanggan.');
    }

    // ------------------------------------------------------------------
    // F — limit existing per endpoint tidak berubah / tidak diperketat
    // ------------------------------------------------------------------

    public function test_payment_status_still_enforces_its_own_existing_limit(): void
    {
        $this->pollStatus(self::PAYMENT_STATUS_LIMIT);

        $response = $this->getJson('/pembayaran/' . self::DUMMY_REFERENCE . '/status');

        $response->assertStatus(429);
        $this->assertNotNull($response->headers->get('Retry-After'), 'Header Retry-After hilang pada 429.');
        $this->assertStringNotContainsString('Too Many Attempts', $response->getContent());
        $this->assertStringContainsString('Terlalu banyak permintaan', $response->getContent());
    }

    public function test_payment_status_allows_the_full_existing_quota_before_throttling(): void
    {
        for ($i = 0; $i < self::PAYMENT_STATUS_LIMIT; $i++) {
            $status = $this->getJson('/pembayaran/' . self::DUMMY_REFERENCE . '/status')->status();

            $this->assertNotSame(
                429,
                $status,
                'Bucket payment-status jadi lebih ketat dari 120/menit: 429 muncul di permintaan ke-' . ($i + 1) . '.'
            );
        }
    }
}
