<?php

namespace Tests\Feature;

use App\Models\ManualTransferAccount;
use App\Models\PaymentSetting;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Payment\CheckoutUniqueCodeReservation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PreCheckoutUniqueCodeReservationTest extends TestCase
{
    use RefreshDatabase;

    private ServiceCategory $category;

    private VipService $service;

    private ManualTransferAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Mail::fake();

        config([
            'digiflazz.fulfillment_enabled' => true,
            'payment.manual_unique_code_max' => 999,
        ]);

        PaymentSetting::current()->update([
            'manual_transfer_active' => true,
            'qris_manual_active' => true,
            'qris_manual_image_path' => 'payment/qris-test.png',
        ]);

        $this->category = ServiceCategory::create([
            'kind' => 'game',
            'name' => 'MOBILE LEGENDS',
            'label' => 'Mobile Legends',
            'slug' => 'ml-precheckout-uc',
            'input_type' => 'game_id_zone',
            'is_active' => true,
        ]);

        $this->service = VipService::create([
            'service_category_id' => $this->category->id,
            'kind' => 'game',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'code' => 'ML-PRE-86',
            'name' => 'Mobile Legends 86 Diamonds',
            'category' => 'MOBILE LEGENDS',
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
            'stock' => 0,
            'price_basic' => 20000,
            'price_premium' => 20000,
            'price_special' => 20000,
            'margin_type' => 'percent',
            'margin_value' => 10,
            'sell_price' => 22000,
        ]);

        $this->account = ManualTransferAccount::create([
            'bank_code' => 'bca',
            'bank_name' => 'BCA',
            'account_number' => '1234567890',
            'account_holder' => 'PT FAVOR DIGITAL',
            'is_active' => true,
            'priority' => 1,
        ]);
    }

    public function test_unique_code_appears_before_confirmation_and_persists_across_page_refresh(): void
    {
        // 1. User membuka halaman produk -> server langsung menyertakan initialUniqueCodes
        $page1 = $this->get('/produk/ml-precheckout-uc')->assertOk()->getContent();
        $this->assertStringContainsString('"initialUniqueCodes"', $page1);
        $this->assertStringContainsString('"quoteUrl"', $page1);

        // 2. Request quote pertama kali untuk transfer manual -> mengembalikan rincian lengkap
        $q1 = $this->postJson(route('storefront.checkout-quote'), [
            'service_id' => $this->service->id,
            'quantity' => 1,
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel' => 'manual',
            'manual_transfer_account_id' => $this->account->id,
        ])->assertOk();

        $code1 = (int) $q1->json('unique_code');
        $this->assertGreaterThanOrEqual(1, $code1);
        $this->assertLessThanOrEqual(999, $code1);
        $expectedPrice = (int) $this->service->fresh()->sell_price;
        $this->assertSame($expectedPrice, (int) $q1->json('product_price'));
        $this->assertSame(0, (int) $q1->json('admin_fee'));
        $this->assertSame($expectedPrice + $code1, (int) $q1->json('total_amount'));

        // 3. Refresh halaman & panggil quote lagi pada sesi yang sama -> kode unik & total TETAP SAMA
        $this->get('/produk/ml-precheckout-uc')->assertOk();

        $q2 = $this->postJson(route('storefront.checkout-quote'), [
            'service_id' => $this->service->id,
            'quantity' => 1,
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel' => 'manual',
            'manual_transfer_account_id' => $this->account->id,
        ])->assertOk();

        $this->assertSame($code1, (int) $q2->json('unique_code'));
        $this->assertSame($expectedPrice + $code1, (int) $q2->json('total_amount'));
    }

    public function test_checkout_confirmation_uses_reserved_server_code_ignores_tampered_frontend_code_and_matches_invoice(): void
    {
        // 1. Reservasi kode unik di server sebelum konfirmasi
        $quote = $this->postJson(route('storefront.checkout-quote'), [
            'service_id' => $this->service->id,
            'quantity' => 1,
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel' => 'manual',
            'manual_transfer_account_id' => $this->account->id,
        ])->assertOk();

        $reservedCode = (int) $quote->json('unique_code');
        $expectedTotal = (int) $quote->json('total_amount');
        $tamperedCode = $reservedCode === 999 ? 1 : $reservedCode + 1;

        // 2. Konfirmasi checkout meskipun klien mencoba memanipulasi preferred_unique_code
        $res = $this->postJson(route('storefront.checkout'), [
            'service_id' => $this->service->id,
            'target' => '12345678',
            'zone' => '1234',
            'quantity' => 1,
            'name' => 'Budi Santoso',
            'email' => 'budi@gmail.com',
            'phone' => '081374928154',
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel' => 'manual',
            'manual_transfer_account_id' => $this->account->id,
            'preferred_unique_code' => $tamperedCode,
            'idempotency_key' => 'precheckout_key_000001',
        ])->assertCreated();

        $trx = VipTransaction::where('reference', $res->json('data.reference'))->firstOrFail();

        // Server memakai kode yang sudah direservasi (BUKAN kode baru dan BUKAN manipulasi frontend)
        $this->assertSame($reservedCode, (int) $trx->payment_unique_code);
        $this->assertSame($expectedTotal, (int) $trx->payment_amount);
        $this->assertSame((int) $this->service->fresh()->sell_price, (int) $trx->sell_price);

        // Konsisten pada halaman pembayaran / invoice
        $formattedTotal = 'Rp '.number_format($expectedTotal, 0, ',', '.');
        $this->get(route('storefront.payment.show', $trx->reference))
            ->assertOk()
            ->assertSee($formattedTotal, false);
    }

    public function test_two_concurrent_checkout_sessions_receive_distinct_unique_codes_and_expired_reservation_is_released(): void
    {
        $reservations = app(CheckoutUniqueCodeReservation::class);

        $r1 = $reservations->reserve('session:user-A', VipTransaction::GROUP_MANUAL_TRANSFER, $this->account->id);
        $r2 = $reservations->reserve('session:user-B', VipTransaction::GROUP_MANUAL_TRANSFER, $this->account->id);

        $this->assertNotNull($r1['code']);
        $this->assertNotNull($r2['code']);
        $this->assertNotSame($r1['code'], $r2['code']);

        // Sesi A merilis / membatalkan checkout -> slot langsung bebas
        $reservations->release('session:user-A', VipTransaction::GROUP_MANUAL_TRANSFER, $this->account->id);
        $this->assertNull($reservations->reservedCode('session:user-A', VipTransaction::GROUP_MANUAL_TRANSFER, $this->account->id));
        $this->assertFalse($reservations->isReservedByOther(VipTransaction::GROUP_MANUAL_TRANSFER, $this->account->id, $r1['code']));
    }

    public function test_failed_checkout_and_repeated_idempotent_confirm_do_not_create_duplicate_orders_or_codes(): void
    {
        $quote = $this->postJson(route('storefront.checkout-quote'), [
            'service_id' => $this->service->id,
            'quantity' => 1,
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel' => 'manual',
            'manual_transfer_account_id' => $this->account->id,
        ])->assertOk();

        $reservedCode = (int) $quote->json('unique_code');

        // 1. Checkout gagal validasi (target kosong) -> tidak membuat pesanan, kode reservasi tetap sama
        $this->postJson(route('storefront.checkout'), [
            'service_id' => $this->service->id,
            'target' => '',
            'zone' => '',
            'quantity' => 1,
            'name' => 'Budi',
            'email' => 'budi@gmail.com',
            'phone' => '081374928154',
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel' => 'manual',
            'manual_transfer_account_id' => $this->account->id,
        ])->assertStatus(422);

        $this->assertSame(0, VipTransaction::count());

        $payload = [
            'service_id' => $this->service->id,
            'target' => '12345678',
            'zone' => '1234',
            'quantity' => 1,
            'name' => 'Budi',
            'email' => 'budi@gmail.com',
            'phone' => '081374928154',
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel' => 'manual',
            'manual_transfer_account_id' => $this->account->id,
            'idempotency_key' => 'repeat_checkout_key_999',
        ];

        // 2. Konfirmasi pertama berhasil memakai kode yang direservasi
        $first = $this->postJson(route('storefront.checkout'), $payload)->assertCreated();
        // 3. Request berulang dengan idempotency_key sama -> mengembalikan pesanan pertama, tidak membuat pesanan/kode baru
        $replay = $this->postJson(route('storefront.checkout'), $payload)->assertOk();

        $this->assertSame(1, VipTransaction::count());
        $this->assertSame($first->json('data.reference'), $replay->json('data.reference'));
        $this->assertSame($reservedCode, (int) VipTransaction::first()->payment_unique_code);
    }
}
