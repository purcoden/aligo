<?php

namespace Tests\Feature;

use App\Models\ManualTransferAccount;
use App\Models\PaymentSetting;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Teks dan tampilan pembayaran: FAVOR hanya transfer bank manual, tanpa janji waktu verifikasi,
 * tanpa menyarankan metode yang tidak tersedia, dan ringkasan checkout memuat kode unik.
 */
class PaymentUxCopyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::fake();
        config(['digiflazz.fulfillment_enabled' => true, 'digiflazz.mode' => 'development', 'vipayment.enabled' => false,
            'tripay.api_key' => null, 'tripay.private_key' => null, 'tripay.merchant_code' => null, 'dev_simulator.enabled' => false]);
    }

    private function order(): VipTransaction
    {
        $cat = ServiceCategory::create(['kind' => 'game', 'name' => 'Mobile Legends', 'slug' => 'ml-ux', 'label' => 'ML', 'input_type' => 'game_id_zone', 'is_active' => true]);
        $svc = VipService::create(['service_category_id' => $cat->id, 'kind' => 'game', 'provider' => 'digiflazz', 'code' => 'ML86', 'name' => '86 Diamonds',
            'category' => 'Mobile Legends', 'status' => 'available', 'is_active' => true, 'price_basic' => 18000, 'price_premium' => 18000, 'price_special' => 18000,
            'margin_type' => 'percent', 'margin_value' => 10]);
        $acc = ManualTransferAccount::create(['bank_name' => 'BCA', 'account_number' => '1234567890', 'account_holder' => 'PT FAVOR', 'is_active' => true, 'sort_order' => 1]);
        PaymentSetting::current()->update(['va_cstore_active' => true, 'qris_active' => true]);

        $ref = $this->postJson('/checkout', ['service_id' => $svc->id, 'target' => '12345678', 'zone' => '1234', 'name' => 'Budi', 'email' => 'budi@gmail.com',
            'phone' => '081374928154', 'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER, 'payment_channel' => 'manual_transfer',
            'manual_transfer_account_id' => $acc->id])->assertStatus(201)->json('data.reference');

        return VipTransaction::where('reference', $ref)->firstOrFail();
    }

    public function test_footer_advertises_only_manual_bank_transfer(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('aligo-footer', $html);
        $this->assertStringContainsString('Konfirmasi Pembayaran', $html);
        $this->assertStringContainsString(route('storefront.payment-confirmation'), $html);

        foreach (['pay-qris', 'pay-ovo', 'pay-gopay', 'pay-shopeepay', 'pay-alfamart', 'pay-indomaret', '-va"', 'pay-bca', 'pay-bri', 'pay-bni', 'metode pembayaran lengkap'] as $claim) {
            $this->assertStringNotContainsString($claim, $html, "Footer tidak boleh memuat klaim: $claim");
        }

        foreach (['QRIS', 'OVO', 'GoPay', 'ShopeePay', 'Virtual Account'] as $name) {
            $this->assertStringNotContainsString('alt="' . $name, $html);
        }
    }

    public function test_payment_pages_make_no_verification_time_promise_and_suggest_no_other_method(): void
    {
        $t = $this->order();
        $unpaid = $this->get("/pembayaran/{$t->reference}")->assertOk()->getContent();

        $t->forceFill(['payment_status' => VipTransaction::PAY_AWAITING_VERIFICATION, 'payment_proof_path' => 'payment-proofs/x.png', 'payment_proof_uploaded_at' => now()])->save();
        $awaiting = $this->get("/pembayaran/{$t->reference}")->assertOk()->getContent();

        foreach ([$unpaid, $awaiting] as $html) {
            $plain = html_entity_decode(strip_tags($html));
            $this->assertDoesNotMatchRegularExpression('/\b1\W{0,4}15\W{0,4}menit/u', $plain);
            $this->assertStringNotContainsString('QRIS biasa', $html);
            $this->assertStringNotContainsString('metode pembayaran lainnya', $html);
            $this->assertStringNotContainsString('lebih cepat', $plain);
        }

        $this->assertStringContainsString('tidak dapat dipastikan', html_entity_decode(strip_tags($unpaid . $awaiting)));
    }

    public function test_mailables_and_confirm_page_do_not_promise_a_verification_time(): void
    {
        foreach (['emails/order-invoice', 'emails/manual-transfer-proof-received', 'store/payment/confirm'] as $view) {
            $src = file_get_contents(resource_path("views/{$view}.blade.php"));

            $this->assertDoesNotMatchRegularExpression('/15(&nbsp;|\s)menit/u', $src, $view);
        }
    }

    public function test_manual_confirm_modal_and_checkout_summary_show_the_final_transfer_amount_rules(): void
    {
        $js = file_get_contents(public_path('assets/js/purchase-panel.js'));

        $this->assertStringNotContainsString('metode pembayaran lainnya', $js);
        $this->assertStringNotContainsString('15&nbsp;menit', $js);
        $this->assertStringContainsString('Total Transfer', $js);
        // Ringkasan checkout menampilkan rincian Harga, Biaya Admin, Kode Unik (direservasi server),
        // dan Total Transfer secara langsung sebelum konfirmasi checkout.
        $this->assertStringContainsString('pp-unique-code-row', $js);
        $this->assertStringContainsString('pp-cta-unique-row', $js);
        $this->assertStringContainsString('Kode Unik', $js);
        $this->assertStringContainsString('initialUniqueCodes', $js);
        $this->assertStringContainsString('preferred_unique_code', $js);
    }

    public function test_product_page_exposes_the_unique_code_range_used_by_the_checkout_summary(): void
    {
        $this->order();
        config(['payment.manual_unique_code_max' => 777]);

        $html = str_replace(' ', '', $this->get('/produk/ml-ux')->assertOk()->getContent());

        $this->assertStringContainsString('"manualUniqueCodeMax":777', $html);
    }

    public function test_real_unique_code_stays_within_the_range_shown_in_the_summary(): void
    {
        $t = $this->order();
        $code = (int) $t->payment_amount - (int) $t->sell_price;

        $this->assertGreaterThanOrEqual(1, $code);
        $this->assertLessThanOrEqual((int) config('payment.manual_unique_code_max', 999), $code);
        $this->get("/pembayaran/{$t->reference}")->assertOk()->assertSee('Rp ' . number_format((int) $t->payment_amount, 0, ',', '.'), false);
    }

    public function test_admin_views_no_longer_describe_the_provider_as_vip_reseller(): void
    {
        foreach ([
            'transactions/index', 'transactions/retry-button-snippet', 'vipayment/partials/order-modal',
            'emails/payment-settled-admin', 'emails/payment-rejected-admin', 'emails/provider-balance-shortage',
        ] as $view) {
            $src = file_get_contents(resource_path("views/{$view}.blade.php"));
            // Komentar kode boleh menyebut riwayat; teks yang tampil tidak.
            $visible = preg_replace(['/\{\{--.*?--\}\}/s', '/\/\*.*?\*\//s', '/^\s*\/\/.*$/m', '/^\s*\*.*$/m'], '', $src);

            $this->assertStringNotContainsString('VIP Reseller', $visible, $view);
            $this->assertStringNotContainsString('lewat Tripay', $visible, $view);
        }
    }

    public function test_floating_whatsapp_does_not_cover_the_mobile_product_form(): void
    {
        $css = file_get_contents(public_path('css/floating-whatsapp.css'));

        $this->assertMatchesRegularExpression('/body\.pp-has-sticky-cta\s+\.fv-wa-float\s*\{[^}]*display:\s*none/s', $css);
        $this->assertStringContainsString('scroll-padding-bottom', $css);
        $this->assertStringContainsString('body.pp-has-sticky-cta {', $css);
    }
}
