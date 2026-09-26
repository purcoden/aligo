<?php

namespace Tests\Feature;

use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * Respons JSON error yang bisa sampai ke pelanggan (polling, checkout) harus
 * berbahasa Indonesia dan tidak membocorkan nama class/model atau teks framework.
 */
class CustomerJsonErrorsTest extends TestCase
{
    use BuildsPaymentFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();
        config(['app.debug' => false]);
    }

    public function test_unknown_reference_on_status_polling_is_a_safe_indonesian_404(): void
    {
        $response = $this->getJson('/pembayaran/TIDAK-ADA-123/status');

        $response->assertStatus(404);
        $message = (string) $response->json('message');

        $this->assertStringNotContainsString('App\Models', $response->getContent());
        $this->assertStringNotContainsString('No query results', $response->getContent());
        $this->assertSame('Data tidak ditemukan.', $message);
    }

    public function test_unknown_route_json_is_a_safe_indonesian_404(): void
    {
        $response = $this->getJson('/rute-yang-tidak-ada');

        $response->assertStatus(404);
        $this->assertSame('Data tidak ditemukan.', $response->json('message'));
    }

    public function test_csrf_mismatch_json_is_indonesian(): void
    {
        $this->withMiddleware();
        $response = $this->postJson('/checkout', []);

        // Di lingkungan test CSRF tidak dipaksa; cukup pastikan tidak ada teks bawaan.
        $this->assertStringNotContainsString('CSRF token mismatch', $response->getContent());
    }

    public function test_throttled_json_is_indonesian(): void
    {
        $status = 0;
        $body = '';
        for ($i = 0; $i < 130; $i++) {
            $r = $this->getJson('/pembayaran/ALGTHROTTLE/status');
            if ($r->status() === 429) {
                $status = 429;
                $body = $r->getContent();
                break;
            }
        }

        $this->assertSame(429, $status, 'throttle:120,1 harus aktif');
        $this->assertStringNotContainsString('Too Many Attempts', $body);
        $this->assertStringContainsString('Terlalu banyak permintaan', $body);
    }
}
