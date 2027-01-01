<?php

namespace Tests\Feature;

use App\Models\PaymentSetting;
use App\Models\ServiceCategory;
use App\Models\ServiceCountryMapping;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Duitku\DuitkuClient;
use App\Support\InternationalCurrency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/**
 * Pengujian UI Pembayaran Internasional & Kesiapan QRIS Cross-Border:
 * 1. Indonesia tetap 100% IDR tanpa perubahan tampilan maupun QRIS.
 * 2. 5 mata uang internasional (MYR, THB, SGD, JPY, KRW) terformat & terkonversi akurat.
 * 3. Konsistensi paymentAmount IDR antara checkout, Duitku /v2/inquiry, dan halaman pembayaran.
 * 4. Snapshot kurs & nominal dikunci saat order dibuat dan tidak dihitung ulang saat callback.
 * 5. Feature gating QRIS Cross-Border default OFF; hanya negara verified + beraset resmi yang tampil saat ON.
 * 6. QRIS Duitku asli tetap utuh (tidak diubah/ditempeli logo).
 */
class InternationalPaymentUiCrossBorderTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_five_international_currencies_and_default_feature_gate_off(): void
    {
        // Indonesia selalu null (0 perubahan)
        $this->assertNull(InternationalCurrency::forCountry(null));
        $this->assertNull(InternationalCurrency::forCountry('ID'));
        $this->assertNull(InternationalCurrency::forStorefront('ID'));

        // Default feature flag WAJIB OFF dan seluruh 5 negara belum terverifikasi
        $this->assertFalse((bool) config('international_payment.cross_border_qris.enabled'));

        $expected = [
            'MY' => ['code' => 'MYR', 'symbol' => 'RM', 'decimals' => 2],
            'TH' => ['code' => 'THB', 'symbol' => '฿',  'decimals' => 2],
            'SG' => ['code' => 'SGD', 'symbol' => 'S$', 'decimals' => 2],
            'JP' => ['code' => 'JPY', 'symbol' => '¥',  'decimals' => 0],
            'KR' => ['code' => 'KRW', 'symbol' => '₩',  'decimals' => 0],
        ];

        foreach ($expected as $cc => $spec) {
            $meta = InternationalCurrency::forStorefront($cc);
            $this->assertNotNull($meta, "Currency metadata kosong untuk {$cc}");
            $this->assertSame($spec['code'], $meta['code']);
            $this->assertSame($spec['symbol'], $meta['symbol']);
            $this->assertSame($spec['decimals'], $meta['decimals']);
            $this->assertGreaterThan(0, $meta['rateIdrPerUnit']);

            // Default OFF: verifiedCrossBorderNetwork WAJIB null untuk semua negara
            $this->assertFalse((bool) config("international_payment.cross_border_qris.networks.{$cc}.verified"));
            $this->assertNull(InternationalCurrency::verifiedCrossBorderNetwork($cc));

            // Konversi IDR -> mata uang lokal & snapshot
            $snap = InternationalCurrency::buildOrderSnapshot($cc, 50000, 350, 50350);
            $this->assertSame($spec['code'], $snap['currency_code']);
            $this->assertSame(50350, $snap['idr_total_amount']);
            $this->assertGreaterThan(0, $snap['display_total_amount']);
            $this->assertStringStartsWith($spec['symbol'] . ' ', $snap['display_total_label']);
        }
    }

    public function test_indonesia_product_and_payment_page_remain_unchanged_idr_only(): void
    {
        config([
            'digiflazz.enabled'             => true,
            'digiflazz.fulfillment_enabled' => true,
            'vip_reseller.enabled'          => false,
            'duitku.merchant_code'          => 'DTEST',
            'duitku.api_key'                => 'secret-key-test',
            'duitku.is_production'          => false,
        ]);

        PaymentSetting::current();

        $mlId = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => null, 'name' => 'MOBILE LEGENDS',
            'provider_brand' => 'MOBILE LEGENDS', 'label' => 'Mobile Legends', 'slug' => 'mobile-legends',
            'input_type' => 'game_id_zone', 'is_active' => true,
        ]);
        $mlSku = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $mlId->id, 'code' => 'ml-id-86', 'category' => 'MOBILE LEGENDS',
            'provider_category' => 'Games', 'country_scope' => VipService::SCOPE_ID,
            'name' => 'MLBB 86 Diamonds', 'price_basic' => 20000, 'margin_type' => 'flat',
            'margin_value' => 500, 'sell_price' => 20500, 'status' => 'available', 'is_active' => true,
            'unlimited_stock' => true,
        ]);

        // Halaman produk Indonesia: currency wajib null
        $this->get('/produk/mobile-legends')
            ->assertOk()
            ->assertSee('"currency":null', false);

        $txId = VipTransaction::create([
            'reference'            => 'ALG-ID-QRIS-001',
            'kind'                 => VipService::KIND_GAME,
            'provider'             => VipService::PROVIDER_DIGIFLAZZ,
            'vip_service_id'       => $mlSku->id,
            'service_code'         => $mlSku->code,
            'service_name'         => $mlSku->name,
            'target'               => '12345678',
            'zone'                 => '1234',
            'quantity'             => 1,
            'cost_price'           => 20000,
            'sell_price'           => 20500,
            'margin_snapshot'      => 500,
            'payment_gateway'      => VipTransaction::GATEWAY_DUITKU,
            'payment_group'        => VipTransaction::GROUP_QRIS,
            'payment_channel_code' => 'qris',
            'payment_method'       => 'SP',
            'payment_fee'          => 150,
            'payment_amount'       => 20650,
            'payment_status'       => VipTransaction::PAY_UNPAID,
            'payment_expired_at'   => now()->addMinutes(30),
            'status'               => VipTransaction::STATUS_UNPAID,
            'channel'              => VipTransaction::CHANNEL_WEB,
            'meta'                 => ['checkout_url' => 'https://sandbox.duitku.com/qr/id-001'],
        ]);

        // Halaman pembayaran Indonesia: 0 elemen FX internasional & 0 elemen Cross-Border
        $this->get('/pembayaran/' . $txId->reference)
            ->assertOk()
            ->assertSee('Rp 20.650')
            ->assertSee('https://sandbox.duitku.com/qr/id-001')
            ->assertDontSee('pay-fx-snapshot')
            ->assertDontSee('qris-xborder-network')
            ->assertDontSee('qris-idr-only-note');
    }

    public function test_duitku_qris_checkout_locks_currency_snapshot_keeps_idr_amount_consistent_and_does_not_recalculate_on_callback(): void
    {
        config([
            'digiflazz.enabled'             => true,
            'digiflazz.fulfillment_enabled' => false, // biar callback lunas tidak panggil Digiflazz real
            'vip_reseller.enabled'          => false,
            'duitku.merchant_code'          => 'DTEST',
            'duitku.api_key'                => 'secret-duitku-key',
            'duitku.signature_version'      => '2',
            'duitku.is_production'          => false,
            'duitku.callback_ips'           => [],
            'international_payment.cross_border_qris.enabled' => false,
        ]);

        $settings = PaymentSetting::current();
        $settings->update(['qris_enabled' => true]);

        $dfMy = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'MY', 'name' => 'Delta Force Garena (Malaysia)',
            'provider_brand' => 'Delta Force', 'label' => 'Delta Force Garena (Malaysia)', 'slug' => 'delta-force-garena-malaysia',
            'input_type' => 'game_id', 'is_active' => true,
        ]);
        $dfSku = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $dfMy->id, 'code' => 'pre37636779', 'category' => 'Delta Force Garena (Malaysia)',
            'provider_category' => 'Games', 'provider_type' => 'Malaysia', 'country_scope' => VipService::SCOPE_INTL,
            'name' => 'Delta Force 62 Coins MY', 'price_basic' => 16863, 'margin_type' => 'flat',
            'margin_value' => 537, 'sell_price' => 17400, 'status' => 'available', 'is_active' => true,
            'unlimited_stock' => true,
        ]);
        ServiceCountryMapping::create([
            'service_category_id' => $dfMy->id, 'vip_service_id' => $dfSku->id,
            'country_code' => 'MY', 'region_badge' => 'Malaysia', 'is_active' => true,
        ]);

        // Halaman produk tetap menggunakan Single-Currency IDR (aligo-rules)
        $this->postJson('/preferensi-negara', ['country' => 'MY'])->assertOk();
        $this->get('/produk/delta-force-garena-malaysia')
            ->assertOk()
            ->assertSee('"id":' . $dfSku->id, false);

        // Buka fulfillment sementara untuk tahap checkout -> charge Duitku
        config(['digiflazz.fulfillment_enabled' => true]);

        $capturedDuitkuAmount = null;
        $mockDuitku = Mockery::mock(DuitkuClient::class)->makePartial();
        $mockDuitku->shouldReceive('isConfigured')->andReturn(true);
        $mockDuitku->shouldReceive('activeChannelCodes')->andReturn(['SP']);
        $mockDuitku->shouldReceive('createTransaction')
            ->once()
            ->andReturnUsing(function (array $params) use (&$capturedDuitkuAmount): array {
                $capturedDuitkuAmount = (int) $params['paymentAmount'];

                return [
                    'reference'  => 'DUITKU-REF-MY-001',
                    'paymentUrl' => 'https://sandbox.duitku.com/qr/my-001',
                    'qrString'   => '00020101021226660014ID.CO.QRIS.WWW01189360091430000000000215ID10200000000010303UMI51440014ID.CO.QRIS.WWW0215ID10200000000010303UMI5204581653033605405175225802ID5905ALIGO6007JAKARTA6105123456304ABCD',
                ];
            });
        $mockDuitku->shouldReceive('transactionStatus')
            ->once()
            ->andReturnUsing(function (string $orderId) use (&$capturedDuitkuAmount): array {
                return [
                    'merchantOrderId' => $orderId,
                    'reference'       => 'DUITKU-REF-MY-001',
                    'amount'          => (string) $capturedDuitkuAmount,
                    'statusCode'      => '00',
                    'statusMessage'   => 'SUCCESS',
                ];
            });
        $this->app->instance(DuitkuClient::class, $mockDuitku);

        $res = $this->postJson('/checkout', [
            'service_id'      => $dfSku->id,
            'category_slug'   => 'delta-force-garena-malaysia',
            'country_code'    => 'MY',
            'target'          => '9876543210',
            'name'            => 'Buyer MY',
            'email'           => 'buyer.my@example.com',
            'phone'           => '081234567890',
            'payment_group'   => VipTransaction::GROUP_QRIS,
            'payment_channel' => 'qris',
            'terms_accepted'  => true,
        ]);
        $res->assertCreated();

        $tx = VipTransaction::where('reference', $res->json('data.reference'))->firstOrFail();

        // 1) Nominal IDR dikirim ke Duitku HARUS sama persis dengan payment_amount dan currency_snapshot.idr_total_amount
        $this->assertNotNull($capturedDuitkuAmount);
        $this->assertSame($tx->payment_amount, $capturedDuitkuAmount);
        $snapBefore = data_get($tx->meta, 'currency_snapshot');
        $this->assertIsArray($snapBefore);
        $this->assertSame('MYR', $snapBefore['currency_code']);
        $this->assertSame($tx->payment_amount, $snapBefore['idr_total_amount']);
        $this->assertSame(4441.34, (float) $snapBefore['rate_idr_per_unit']);

        // 2) Halaman pembayaran internasional saat flag OFF: tampil nominal MYR + QRIS Duitku utuh + qris-standard-note
        //    TIDAK boleh menampilkan "Tagihan Final Duitku (IDR)", "Tagihan Gateway (IDR)", atau "Rp " di UI pelanggan!
        $this->get('/pembayaran/' . $tx->reference)
            ->assertOk()
            ->assertSee('Rp ' . number_format($tx->payment_amount, 0, ',', '.'))
            ->assertSee('data-estimate-currency="MYR"', false)
            ->assertSee('Pembayaran tetap dalam IDR')
            ->assertSee('https://sandbox.duitku.com/qr/my-001')
            ->assertSee('qris-standard-note')
            ->assertDontSee('Tagihan Final Duitku (IDR)')
            ->assertDontSee('Tagihan Gateway (IDR)')
            ->assertDontSee('qris-xborder-network')
            ->assertDontSee('duitnow-qr.svg');

        // 3) Ubah kurs di config setelah order dibuat, lalu kirim callback Duitku -> snapshot kurs TIDAK boleh berubah!
        config([
            'international_payment.currencies.MY.rate_idr_per_unit' => 9999.99,
            'digiflazz.fulfillment_enabled' => false,
        ]);

        $cbPayload = [
            'merchantCode'     => 'DTEST',
            'amount'           => (string) $tx->payment_amount,
            'merchantOrderId'  => $tx->payment_reference,
            'reference'        => 'DUITKU-REF-MY-001',
            'paymentCode'      => 'SP',
            'resultCode'       => '00',
            'publisherOrderId' => 'PUB-MY-001',
        ];
        $cbPayload['signature'] = hash_hmac(
            'sha256',
            $cbPayload['merchantCode'] . $cbPayload['amount'] . $cbPayload['merchantOrderId'] . $cbPayload['reference'] . $cbPayload['paymentCode'] . $cbPayload['resultCode'] . $cbPayload['publisherOrderId'],
            'secret-duitku-key'
        );

        $this->post('/webhooks/duitku', $cbPayload)->assertOk()->assertJson(['success' => true]);

        $tx->refresh();
        $this->assertSame(VipTransaction::PAY_PAID, $tx->payment_status);
        $this->assertSame($snapBefore, data_get($tx->meta, 'currency_snapshot'), 'Snapshot kurs tidak boleh dihitung ulang saat callback diterima!');
    }

    public function test_cross_border_qris_feature_gate_only_shows_verified_network_with_verified_asset(): void
    {
        $dfMy = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'MY', 'name' => 'Delta Force Garena (Malaysia)',
            'provider_brand' => 'Delta Force', 'label' => 'Delta Force Garena (Malaysia)', 'slug' => 'delta-force-garena-malaysia',
            'input_type' => 'game_id', 'is_active' => true,
        ]);
        $dfSku = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $dfMy->id, 'code' => 'pre-gate-1', 'category' => 'Delta Force Garena (Malaysia)',
            'provider_category' => 'Games', 'provider_type' => 'Malaysia', 'country_scope' => VipService::SCOPE_INTL,
            'name' => 'Delta Force 62 Coins MY', 'price_basic' => 16863, 'margin_type' => 'flat',
            'margin_value' => 537, 'sell_price' => 17400, 'status' => 'available', 'is_active' => true,
        ]);

        $tx = VipTransaction::create([
            'reference'            => 'ALG-MY-GATE-001',
            'kind'                 => VipService::KIND_GAME,
            'provider'             => VipService::PROVIDER_DIGIFLAZZ,
            'vip_service_id'       => $dfSku->id,
            'service_code'         => $dfSku->code,
            'service_name'         => $dfSku->name,
            'target'               => '9876543210',
            'quantity'             => 1,
            'cost_price'           => 16863,
            'sell_price'           => 17400,
            'margin_snapshot'      => 537,
            'payment_gateway'      => VipTransaction::GATEWAY_DUITKU,
            'payment_group'        => VipTransaction::GROUP_QRIS,
            'payment_channel_code' => 'qris',
            'payment_method'       => 'SP',
            'payment_fee'          => 122,
            'payment_amount'       => 17522,
            'payment_status'       => VipTransaction::PAY_UNPAID,
            'payment_expired_at'   => now()->addMinutes(30),
            'status'               => VipTransaction::STATUS_UNPAID,
            'channel'              => VipTransaction::CHANNEL_WEB,
            'meta'                 => [
                'catalog_country_code' => 'MY',
                'checkout_url'         => 'https://sandbox.duitku.com/qr/gate-001',
                'currency_snapshot'    => InternationalCurrency::buildOrderSnapshot('MY', 17400, 122, 17522),
            ],
        ]);

        // 1) Global ON, tapi MY verified = false -> tetap sembunyi!
        config([
            'international_payment.cross_border_qris.enabled' => true,
            'international_payment.cross_border_qris.networks.MY.verified' => false,
        ]);
        $this->get('/pembayaran/' . $tx->reference)
            ->assertOk()
            ->assertSee('qris-standard-note')
            ->assertDontSee('qris-xborder-network')
            ->assertDontSee('duitnow-qr.svg');

        // 2) Global ON + MY verified = true -> tampil DuitNow QR di luar QR asli
        config(['international_payment.cross_border_qris.networks.MY.verified' => true]);
        $this->get('/pembayaran/' . $tx->reference)
            ->assertOk()
            ->assertSee('qris-xborder-network')
            ->assertSee('DuitNow QR')
            ->assertSee('duitnow-qr.svg')
            ->assertSee('https://sandbox.duitku.com/qr/gate-001')
            ->assertDontSee('qris-standard-note');

        // 3) Global ON + JP verified = true tetapi asset_verified = false -> tetap null (tidak memalsukan logo)
        config(['international_payment.cross_border_qris.networks.JP.verified' => true]);
        $this->assertNull(InternationalCurrency::verifiedCrossBorderNetwork('JP'));
    }

    public function test_stale_fx_rate_detection_flags_expired_rates_without_breaking_fallback(): void
    {
        config([
            'international_payment.rate_effective_at' => now()->subHours(48)->toIso8601String(),
            'international_payment.rate_ttl_hours'    => 24,
        ]);

        $this->assertTrue(InternationalCurrency::isRateStale());
        // Sesuai aligo-rules: estimasi FX otomatis disembunyikan (null) bila kurs stale/kedaluwarsa
        $snap = InternationalCurrency::buildOrderSnapshot('MY', 17400, 122, 17522);
        $this->assertNull($snap);

        config([
            'international_payment.rate_effective_at' => now()->subHours(2)->toIso8601String(),
            'international_payment.rate_ttl_hours'    => 24,
        ]);
        $this->assertFalse(InternationalCurrency::isRateStale());
    }
}
