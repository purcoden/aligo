<?php

namespace Tests\Feature;

use App\Mail\Transport\BrevoApiTransport;
use App\Models\Customer;
use App\Models\CustomerEmailVerification;
use App\Models\ManualTransferAccount;
use App\Models\PaymentSetting;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Support\PaymentChannelCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CheckoutPaymentQrisAndOtpUpdateTest extends TestCase
{
    use RefreshDatabase;

    private ServiceCategory $category;

    private VipService $service;

    private ManualTransferAccount $bcaAccount;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::preventStrayRequests();

        config([
            'digiflazz.mode' => 'development',
            'digiflazz.fulfillment_enabled' => true,
            'digiflazz.allow_production_transactions' => false,
            'vipayment.enabled' => false,
        ]);

        $this->category = ServiceCategory::create([
            'kind' => 'game',
            'name' => 'Mobile Legends',
            'slug' => 'ml-checkout-update',
            'label' => 'Mobile Legends',
            'input_type' => 'game_id_zone',
            'is_active' => true,
        ]);

        $this->service = VipService::create([
            'service_category_id' => $this->category->id,
            'kind' => 'game',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'code' => 'ML86-UPD',
            'name' => '86 Diamonds',
            'category' => 'Mobile Legends',
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
            'stock' => 0,
            'price_basic' => 18000,
            'price_premium' => 18000,
            'price_special' => 18000,
            'margin_type' => 'fixed',
            'margin_value' => 2000,
            'sell_price' => 20000,
        ]);

        $this->bcaAccount = ManualTransferAccount::create([
            'bank_code' => 'bca',
            'bank_name' => 'Bank Central Asia (BCA)',
            'account_number' => '1234567890',
            'account_holder' => 'PT FAVOR',
            'is_active' => true,
            'priority' => 1,
        ]);
    }

    public function test_preferred_unique_code_is_consistent_across_checkout_db_payment_page_and_not_double_counted(): void
    {
        Mail::fake();
        Http::fake();

        $res = $this->postJson('/checkout', [
            'service_id' => $this->service->id,
            'target' => '12345678',
            'zone' => '1234',
            'name' => 'Budi Santoso',
            'email' => 'budi@gmail.com',
            'phone' => '081374928154',
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel' => 'manual',
            'manual_transfer_account_id' => $this->bcaAccount->id,
            'preferred_unique_code' => 347,
        ]);

        $res->assertCreated();

        $trx = VipTransaction::firstOrFail();
        $expectedBase = (int) $this->service->fresh()->sell_price;
        $expectedTotal = $expectedBase + 347;
        $this->assertSame($expectedBase, (int) $trx->sell_price);
        $this->assertSame(347, (int) $trx->payment_unique_code);
        $this->assertSame($expectedTotal, (int) $trx->payment_amount);

        // Halaman pembayaran menampilkan nominal akhir konsisten (tidak ditambah 2x).
        $this->get(route('storefront.payment.show', $trx->reference))
            ->assertOk()
            ->assertSee('Rp '.number_format($expectedTotal, 0, ',', '.'), false);

        // Checkout kedua dengan preferred_unique_code yang sama harus fallback ke kode unik lain yang tersedia.
        $res2 = $this->postJson('/checkout', [
            'service_id' => $this->service->id,
            'target' => '87654321',
            'zone' => '4321',
            'name' => 'Siti Aminah',
            'email' => 'siti@gmail.com',
            'phone' => '081374928155',
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel' => 'manual',
            'manual_transfer_account_id' => $this->bcaAccount->id,
            'preferred_unique_code' => 347,
        ]);

        $res2->assertCreated();
        $trx2 = VipTransaction::where('id', '!=', $trx->id)->firstOrFail();
        $this->assertNotSame(347, (int) $trx2->payment_unique_code);
        $this->assertSame($expectedBase + (int) $trx2->payment_unique_code, (int) $trx2->payment_amount);
    }

    public function test_qris_manual_appears_in_storefront_catalog_when_active_with_image_and_supports_checkout(): void
    {
        Mail::fake();
        Http::fake();

        $setting = PaymentSetting::current();
        $setting->fill([
            'qris_manual_active' => true,
            'qris_manual_image_path' => 'assets/images/payment/qris.webp',
            'qris_manual_merchant_name' => 'FAVOR Digital',
            'qris_manual_fee_type' => 'flat',
            'qris_manual_fee_value' => 0,
            'qris_manual_min_amount' => 0,
        ])->save();

        $catalog = PaymentChannelCatalog::forStorefront();
        $this->assertArrayHasKey('qris_manual', $catalog);
        $this->assertSame('qris_manual', $catalog['qris_manual']['methods'][0]['code']);

        $res = $this->postJson('/checkout', [
            'service_id' => $this->service->id,
            'target' => '12345678',
            'zone' => '1234',
            'name' => 'Rina',
            'email' => 'rina@gmail.com',
            'phone' => '081374928156',
            'payment_group' => VipTransaction::GROUP_QRIS_MANUAL,
            'payment_channel' => 'qris_manual',
            'preferred_unique_code' => 215,
        ]);

        $res->assertCreated();
        $trx = VipTransaction::firstOrFail();
        $expectedBase = (int) $this->service->fresh()->sell_price;
        $this->assertSame(VipTransaction::GROUP_QRIS_MANUAL, $trx->payment_group);
        $this->assertSame(215, (int) $trx->payment_unique_code);
        $this->assertSame($expectedBase + 215, (int) $trx->payment_amount);
    }

    public function test_blu_bca_and_regular_bca_use_distinct_existing_logos_even_for_legacy_bank_codes(): void
    {
        $bluExplicit = ManualTransferAccount::create([
            'bank_code' => 'blu',
            'bank_name' => 'blu by BCA Digital',
            'account_number' => '0011223344',
            'account_holder' => 'PT FAVOR',
            'is_active' => true,
            'priority' => 2,
        ]);

        $bluLegacyOther = ManualTransferAccount::create([
            'bank_code' => 'other',
            'bank_name' => 'Blue BCA',
            'account_number' => '0055667788',
            'account_holder' => 'PT FAVOR',
            'is_active' => true,
            'priority' => 3,
        ]);

        $this->assertStringEndsWith('/assets/images/payment/bca-manual.webp', $this->bcaAccount->logo_url);
        $this->assertStringEndsWith('/assets/images/payment/blu-bca.svg', $bluExplicit->logo_url);
        $this->assertStringEndsWith('/assets/images/payment/blu-bca.svg', $bluLegacyOther->logo_url);
        $this->assertNotSame($this->bcaAccount->logo_url, $bluExplicit->logo_url);
        $this->assertFileExists(public_path('assets/images/payment/blu-bca.svg'));
        $this->assertFileExists(public_path('assets/images/payment/bca-manual.webp'));
    }

    public function test_registration_otp_sends_via_brevo_even_when_registration_mail_from_is_empty_and_verifies_account(): void
    {
        config([
            'registration.otp_enabled' => true,
            'registration.mail.from_address' => '',
            'registration.mail.from_name' => '',
            'mail.default' => 'brevo',
            'mail.from.address' => 'noreply@favordigital.id',
            'mail.from.name' => 'FAVOR Digital',
            'services.brevo.api_key' => 'xkeysib-test-only-otp-key',
            'services.brevo.endpoint' => BrevoApiTransport::DEFAULT_ENDPOINT,
        ]);
        Mail::purge('brevo');

        $capturedOtp = null;
        Http::fake([
            BrevoApiTransport::DEFAULT_ENDPOINT => function (Request $request) use (&$capturedOtp) {
                $text = (string) ($request->data()['textContent'] ?? '');
                if (preg_match('/\b(\d{6})\b/', $text, $m) === 1) {
                    $capturedOtp = $m[1];
                }

                return Http::response(['messageId' => '<otp-test@brevo.test>'], 201);
            },
        ]);

        $registerRes = $this->post(route('storefront.register.submit'), [
            'name' => 'Dina Marlina',
            'username' => 'dinamarlina',
            'email' => 'dina@gmail.com',
            'phone' => '081374928199',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $registerRes->assertRedirect(route('storefront.verify-email'));
        $this->assertNotNull($capturedOtp, 'OTP 6 digit harus terkirim ke Brevo API');

        Http::assertSent(function (Request $request): bool {
            $data = $request->data();

            return $request->url() === BrevoApiTransport::DEFAULT_ENDPOINT
                && ($data['sender']['email'] ?? null) === 'noreply@favordigital.id'
                && ($data['to'][0]['email'] ?? null) === 'dina@gmail.com';
        });

        $verification = CustomerEmailVerification::firstOrFail();
        $this->assertSame(CustomerEmailVerification::DELIVERY_SENT, $verification->delivery_status);
        $this->assertTrue($verification->expires_at->isFuture());

        // Kode salah ditolak.
        $wrongCode = $capturedOtp === '000000' ? '111111' : '000000';
        $this->post(route('storefront.verify-email.submit'), ['code' => $wrongCode])
            ->assertSessionHasErrors('code');

        // Kode benar memverifikasi & melogin-kan pelanggan.
        $this->post(route('storefront.verify-email.submit'), ['code' => $capturedOtp])
            ->assertRedirect(route('storefront.dashboard.index'));

        $customer = Customer::where('email', 'dina@gmail.com')->firstOrFail();
        $this->assertTrue($customer->hasVerifiedEmail());
    }
}
