<?php

namespace Tests\Feature\Payment;

use App\Models\VipTransaction;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * Unduh QRIS: rute same-origin yang mengirim gambar tervalidasi sebagai
 * attachment (bukan redirect ke URL QR, bukan HTML/berkas kosong).
 */
class QrisDownloadTest extends TestCase
{
    use BuildsPaymentFixtures;

    /** PNG 1x1 valid. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();
    }

    private function qrisTransaction(string $group, array $meta): VipTransaction
    {
        return $this->paidTransaction(['payment_status' => VipTransaction::PAY_UNPAID, 'payment_group' => $group, 'meta' => $meta]);
    }

    public function test_gateway_qris_is_served_as_a_png_attachment_without_redirect(): void
    {
        Http::fake(['qr.example.com/*' => Http::response(base64_decode(self::PNG), 200, ['Content-Type' => 'image/png'])]);
        $trx = $this->qrisTransaction(VipTransaction::GROUP_QRIS, ['qr_code_url' => 'https://qr.example.com/abc']);

        $res = $this->get(route('storefront.payment.qris-download', $trx->reference));

        $res->assertOk();
        $this->assertSame('image/png', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename="QRIS-' . $trx->reference . '.png"', $res->headers->get('Content-Disposition'));
        $this->assertSame(base64_decode(self::PNG), $res->getContent());
    }

    public function test_manual_qris_uses_the_snapshot_image_url(): void
    {
        Http::fake(['cdn.example.com/*' => Http::response(base64_decode(self::PNG), 200)]);
        $trx = $this->qrisTransaction(VipTransaction::GROUP_QRIS_MANUAL, ['qris_manual_image_url' => 'https://cdn.example.com/qris.png']);

        $this->get(route('storefront.payment.qris-download', $trx->reference))->assertOk();
    }

    public function test_html_error_page_is_rejected_not_downloaded(): void
    {
        Http::fake(['qr.example.com/*' => Http::response('<html>Not found</html>', 200, ['Content-Type' => 'image/png'])]);
        $trx = $this->qrisTransaction(VipTransaction::GROUP_QRIS, ['qr_code_url' => 'https://qr.example.com/abc']);

        $res = $this->getJson(route('storefront.payment.qris-download', $trx->reference));

        $res->assertStatus(502)->assertJsonPath('message', fn ($m) => str_contains($m, 'QRIS belum bisa diunduh'));
        $this->assertStringNotContainsString('html', strtolower($res->getContent()));
    }

    public function test_empty_and_upstream_error_bodies_are_rejected(): void
    {
        $trx = $this->qrisTransaction(VipTransaction::GROUP_QRIS, ['qr_code_url' => 'https://qr.example.com/abc']);

        Http::fake(['qr.example.com/*' => Http::response('', 200)]);
        $this->getJson(route('storefront.payment.qris-download', $trx->reference))->assertStatus(502);

        Http::fake(['qr.example.com/*' => Http::response(base64_decode(self::PNG), 500)]);
        $this->getJson(route('storefront.payment.qris-download', $trx->reference))->assertStatus(502);
    }

    public function test_non_qris_groups_and_unsafe_urls_are_not_downloadable(): void
    {
        Http::fake();
        $va = $this->qrisTransaction(VipTransaction::GROUP_VIRTUAL_ACCOUNT, ['qr_code_url' => 'https://qr.example.com/abc']);
        $this->getJson(route('storefront.payment.qris-download', $va->reference))->assertNotFound();

        foreach (['http://127.0.0.1/x', 'http://192.168.1.5/x', 'file:///etc/passwd', 'http://localhost/x'] as $url) {
            $trx = $this->qrisTransaction(VipTransaction::GROUP_QRIS, ['qr_code_url' => $url]);
            $this->getJson(route('storefront.payment.qris-download', $trx->reference))->assertNotFound();
        }

        Http::assertNothingSent();
    }
}
