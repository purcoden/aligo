<?php

namespace Tests\Feature\Payment;

use App\Models\VipTransaction;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;
use Tests\Unit\QrisQrGeneratorTest;

class NativeDuitkuQrisTest extends TestCase
{
    use BuildsPaymentFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();
    }

    private function createDuitkuQris(array $overrides = []): VipTransaction
    {
        $qrString = QrisQrGeneratorTest::validEmvQris('ALIGO DIGITAL', 25500);

        return $this->paidTransaction(array_merge([
            'payment_status'       => VipTransaction::PAY_UNPAID,
            'payment_gateway'      => VipTransaction::GATEWAY_DUITKU,
            'payment_group'        => VipTransaction::GROUP_QRIS,
            'payment_channel_code' => 'qris',
            'payment_method'       => 'SP',
            'payment_amount'       => 25500,
            'payment_fee'          => 500,
            'payment_expired_at'   => now()->addMinutes(45),
            'customer_email'       => 'buyer@example.com',
            'customer_phone'       => '081234567890',
            'meta'                 => [
                'duitku_reference' => 'DS123456789',
                'qr_string'        => $qrString,
                'checkout_url'     => 'https://passport.duitku.com/topup/pay/should-not-redirect',
            ],
        ], $overrides));
    }

    public function test_owner_sees_native_qris_card_and_can_render_and_download_png(): void
    {
        $trx = $this->createDuitkuQris();

        $session = ['fulfillment.granted' => [$trx->reference => now()->getTimestamp()]];

        $page = $this->withSession($session)->get(route('storefront.payment.show', $trx->reference));
        $page->assertOk();
        $page->assertSee('data-role="native-qris-card"', false);
        $page->assertSee(route('storefront.payment.qris-image', $trx->reference), false);
        $page->assertSee(route('storefront.payment.qris-download', $trx->reference), false);
        $page->assertSee('ALIGO DIGITAL');
        $page->assertSee('Unduh QRIS');
        $page->assertSee('Salin No. Referensi');
        $page->assertDontSee('https://passport.duitku.com/topup/pay/should-not-redirect');
        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));

        $img = $this->withSession($session)->get(route('storefront.payment.qris-image', $trx->reference));
        $img->assertOk();
        $this->assertSame('image/png', $img->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', (string) $img->headers->get('Cache-Control'));
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $img->getContent());

        $dl = $this->withSession($session)->get(route('storefront.payment.qris-download', $trx->reference));
        $dl->assertOk();
        $this->assertSame('image/png', $dl->headers->get('Content-Type'));
        $this->assertStringContainsString(
            'attachment; filename="QRIS-' . $trx->reference . '.png"',
            (string) $dl->headers->get('Content-Disposition')
        );
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $dl->getContent());
    }

    public function test_unauthorized_user_cannot_view_or_download_another_users_duitku_qris(): void
    {
        $trx = $this->createDuitkuQris();

        $page = $this->get(route('storefront.payment.show', $trx->reference));
        $page->assertOk();
        $page->assertSee('data-role="qris-access-gate"', false);
        $page->assertDontSee(route('storefront.payment.qris-image', $trx->reference), false);
        $page->assertDontSee('https://passport.duitku.com/topup/pay/should-not-redirect');

        $this->getJson(route('storefront.payment.qris-image', $trx->reference))->assertForbidden();
        $this->getJson(route('storefront.payment.qris-download', $trx->reference))->assertForbidden();

        // Verifikasi kepemilikan memakai mekanisme OrderAccess yang sudah ada.
        $verify = $this->post(route('storefront.payment.verify', $trx->reference), [
            'contact' => 'buyer@example.com',
        ]);
        $verify->assertRedirect(route('storefront.payment.show', $trx->reference));

        $this->get(route('storefront.payment.qris-image', $trx->reference))->assertOk();
        $this->get(route('storefront.payment.qris-download', $trx->reference))->assertOk();
    }

    public function test_missing_or_invalid_qr_string_shows_safe_fallback_without_external_redirect(): void
    {
        foreach ([null, '', 'invalid-emv-string'] as $badPayload) {
            $trx = $this->createDuitkuQris([
                'meta' => [
                    'duitku_reference' => 'DS999',
                    'qr_string'        => $badPayload,
                    'checkout_url'     => 'https://passport.duitku.com/topup/pay/external-fallback',
                ],
            ]);
            $session = ['fulfillment.granted' => [$trx->reference => now()->getTimestamp()]];

            $page = $this->withSession($session)->get(route('storefront.payment.show', $trx->reference));
            $page->assertOk();
            $page->assertSee('data-role="qris-invalid-fallback"', false);
            $page->assertDontSee('https://passport.duitku.com/topup/pay/external-fallback');

            $this->withSession($session)->getJson(route('storefront.payment.qris-image', $trx->reference))->assertNotFound();
            $this->withSession($session)->getJson(route('storefront.payment.qris-download', $trx->reference))->assertNotFound();
        }
    }

    public function test_paid_and_expired_qris_cannot_serve_qr_and_status_polling_works(): void
    {
        $paid = $this->createDuitkuQris(['payment_status' => VipTransaction::PAY_PAID]);
        $session = ['fulfillment.granted' => [$paid->reference => now()->getTimestamp()]];

        $this->withSession($session)->getJson(route('storefront.payment.qris-image', $paid->reference))->assertNotFound();
        $this->withSession($session)->getJson(route('storefront.payment.qris-download', $paid->reference))->assertNotFound();

        $poll = $this->withSession($session)->getJson(route('storefront.payment.status', $paid->reference));
        $poll->assertOk()
            ->assertJsonPath('data.payment_status', VipTransaction::PAY_PAID)
            ->assertJsonPath('data.is_settled', true);

        $expired = $this->createDuitkuQris(['payment_expired_at' => now()->subMinute()]);
        $expSession = ['fulfillment.granted' => [$expired->reference => now()->getTimestamp()]];
        $this->withSession($expSession)->getJson(route('storefront.payment.qris-image', $expired->reference))->assertNotFound();
        $this->withSession($expSession)->getJson(route('storefront.payment.qris-download', $expired->reference))->assertNotFound();
    }

    public function test_va_cstore_and_ewallet_views_have_no_regression(): void
    {
        $va = $this->paidTransaction([
            'payment_status'       => VipTransaction::PAY_UNPAID,
            'payment_gateway'      => VipTransaction::GATEWAY_DUITKU,
            'payment_group'        => VipTransaction::GROUP_VIRTUAL_ACCOUNT,
            'payment_channel_code' => 'bca',
            'payment_expired_at'   => now()->addMinutes(45),
            'meta'                 => ['va_number' => '7001234567890', 'va_bank' => 'bca'],
        ]);
        $this->get(route('storefront.payment.show', $va->reference))
            ->assertOk()
            ->assertSee('7001234567890')
            ->assertDontSee('data-role="native-qris-card"', false);

        $cstore = $this->paidTransaction([
            'payment_status'       => VipTransaction::PAY_UNPAID,
            'payment_gateway'      => VipTransaction::GATEWAY_DUITKU,
            'payment_group'        => VipTransaction::GROUP_CSTORE,
            'payment_channel_code' => 'alfamart',
            'payment_expired_at'   => now()->addMinutes(45),
            'meta'                 => ['payment_code' => '88801234567', 'store' => 'alfamart'],
        ]);
        $this->get(route('storefront.payment.show', $cstore->reference))
            ->assertOk()
            ->assertSee('88801234567');

        $ewallet = $this->paidTransaction([
            'payment_status'       => VipTransaction::PAY_UNPAID,
            'payment_gateway'      => VipTransaction::GATEWAY_DUITKU,
            'payment_group'        => VipTransaction::GROUP_EWALLET,
            'payment_channel_code' => 'dana',
            'payment_expired_at'   => now()->addMinutes(45),
            'meta'                 => ['pay_url' => 'https://passport.duitku.com/ewallet/dana'],
        ]);
        $this->get(route('storefront.payment.show', $ewallet->reference))
            ->assertOk()
            ->assertSee('https://passport.duitku.com/ewallet/dana');
    }
}
