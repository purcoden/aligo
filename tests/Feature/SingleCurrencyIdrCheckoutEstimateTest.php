<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\ServiceCountryMapping;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Support\InternationalCurrency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SingleCurrencyIdrCheckoutEstimateTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        InternationalCurrency::forgetLiveRatesCache();
        parent::tearDown();
    }

    public function test_decimal_safe_fx_estimate_formula_across_all_five_active_currencies_including_service_fee(): void
    {
        config([
            'international_payment.rate_effective_at' => Carbon::now()->subHour()->toIso8601String(),
            'international_payment.rate_ttl_hours'    => 24,
            'international_payment.currencies.MY.rate_idr_per_unit' => 4000.0,
            'international_payment.currencies.SG.rate_idr_per_unit' => 12500.0,
            'international_payment.currencies.TH.rate_idr_per_unit' => 500.0,
            'international_payment.currencies.JP.rate_idr_per_unit' => 110.0,
            'international_payment.currencies.KR.rate_idr_per_unit' => 12.0,
        ]);
        InternationalCurrency::forgetLiveRatesCache();

        // Total IDR final = harga produk Rp 25.000 + biaya layanan Rp 1.500 = Rp 26.500
        $productIdr = 25000;
        $feeIdr = 1500;
        $totalIdr = $productIdr + $feeIdr;

        $expected = [
            'MY' => [6.63,  'RM 6.63'],     // 26500 / 4000 = 6.625 -> HALF_UP = 6.63
            'SG' => [2.12,  'S$ 2.12'],     // 26500 / 12500 = 2.12
            'TH' => [53.00, '฿ 53.00'],     // 26500 / 500 = 53.00
            'JP' => [241.0, '¥ 241'],       // 26500 / 110 = 240.909... -> 241
            'KR' => [2208.0,'₩ 2,208'],     // 26500 / 12 = 2208.333... -> 2208
        ];

        foreach ($expected as $cc => [$expectedFloat, $expectedLabel]) {
            $converted = InternationalCurrency::convertFromIdr($totalIdr, $cc);
            $this->assertSame($expectedFloat, $converted, "Formula mismatch for {$cc}");
            $this->assertSame($expectedLabel, InternationalCurrency::formatForeign($converted, $cc));

            $snap = InternationalCurrency::buildOrderSnapshot($cc, $productIdr, $feeIdr, $totalIdr);
            $this->assertNotNull($snap);
            $this->assertSame($totalIdr, $snap['idr_total_amount']);
            $this->assertSame($expectedFloat, $snap['display_total_amount']);
            $this->assertSame($expectedLabel, $snap['display_total_label']);
        }
    }

    public function test_stale_or_missing_fx_rates_hide_estimate_without_blocking_idr_checkout(): void
    {
        // Stale rate (> 24 jam)
        config([
            'international_payment.rate_effective_at' => Carbon::now()->subHours(30)->toIso8601String(),
            'international_payment.rate_ttl_hours'    => 24,
        ]);
        InternationalCurrency::forgetLiveRatesCache();

        $this->assertTrue(InternationalCurrency::isRateStale());
        $this->assertNull(InternationalCurrency::forCheckoutEstimate('MY'));
        $this->assertNull(InternationalCurrency::buildOrderSnapshot('MY', 25000, 1500, 26500));

        // Indonesia selalu null (tidak ada estimasi kurs asing)
        config(['international_payment.rate_effective_at' => Carbon::now()->subMinute()->toIso8601String()]);
        InternationalCurrency::forgetLiveRatesCache();
        $this->assertNull(InternationalCurrency::forCheckoutEstimate('ID'));
        $this->assertNull(InternationalCurrency::forCheckoutEstimate(null));
    }

    public function test_international_product_page_uses_idr_only_no_navbar_selector_and_shows_checkout_estimate_only_when_fresh(): void
    {
        config([
            'international_catalog.countries.MY.enabled' => true,
            'international_payment.rate_effective_at'    => Carbon::now()->subHour()->toIso8601String(),
            'international_payment.rate_ttl_hours'       => 24,
        ]);
        InternationalCurrency::forgetLiveRatesCache();

        $cat = ServiceCategory::create([
            'kind'         => VipService::KIND_GAME,
            'name'         => 'PUBG Mobile (Malaysia)',
            'label'        => 'PUBG Mobile (Malaysia)',
            'slug'         => 'pubg-mobile-malaysia',
            'country_code' => 'MY',
            'is_active'    => true,
        ]);

        $sku = VipService::create([
            'provider'              => VipService::PROVIDER_DIGIFLAZZ,
            'kind'                  => VipService::KIND_GAME,
            'country_scope'         => VipService::SCOPE_INTL,
            'code'                  => 'pubg-my-60',
            'category'              => 'PUBG Mobile (Malaysia)',
            'name'                  => 'PUBG Mobile Global 60 UC',
            'price_basic'           => 14000,
            'price_premium'         => 14000,
            'price_special'         => 14000,
            'status'                => 'available',
            'unlimited_stock'       => true,
            'buyer_product_status'  => true,
            'seller_product_status' => true,
            'is_active'             => true,
            'margin_type'           => 'flat',
            'margin_value'          => 350,
        ]);

        ServiceCountryMapping::create([
            'service_category_id' => $cat->id,
            'vip_service_id'      => $sku->id,
            'country_code'        => 'MY',
            'region_badge'        => 'Malaysia',
            'is_active'           => true,
        ]);

        $html = $this->get('/produk/pubg-mobile-malaysia')->assertOk()->getContent();

        // Tombol pemilih negara/mata uang di navbar sudah dihapus
        $this->assertStringNotContainsString('id="ag-country-selector"', $html);
        $this->assertStringNotContainsString('country-selector.css', $html);

        // #product-data memiliki currency=null (IDR-only) dan checkoutEstimate untuk MY
        preg_match('/<script type="application\/json" id="product-data">(.*?)<\/script>/s', $html, $m);
        $this->assertNotEmpty($m[1] ?? '');
        $payload = json_decode(trim($m[1]), true);
        $this->assertNull($payload['currency']);
        $this->assertIsArray($payload['checkoutEstimate']);
        $this->assertSame('MYR', $payload['checkoutEstimate']['code']);
        $this->assertFalse($payload['checkoutEstimate']['rateIsStale']);

        // Saat kurs stale -> checkoutEstimate disembunyikan (null), halaman tetap 200 OK IDR
        config(['international_payment.rate_effective_at' => Carbon::now()->subHours(48)->toIso8601String()]);
        InternationalCurrency::forgetLiveRatesCache();

        $staleHtml = $this->get('/produk/pubg-mobile-malaysia')->assertOk()->getContent();
        preg_match('/<script type="application\/json" id="product-data">(.*?)<\/script>/s', $staleHtml, $m2);
        $payloadStale = json_decode(trim($m2[1]), true);
        $this->assertNull($payloadStale['currency']);
        $this->assertNull($payloadStale['checkoutEstimate']);
    }

    public function test_payment_and_invoice_pages_always_display_official_idr_billing_with_optional_fx_estimate_note(): void
    {
        $tx = VipTransaction::create([
            'reference'         => 'ALG-IDR-EST-01',
            'kind'              => 'game',
            'provider'          => 'digiflazz',
            'service_code'      => 'pubg-my-60',
            'service_name'      => 'PUBG Mobile Global 60 UC',
            'target'            => '5123456789',
            'quantity'          => 1,
            'cost_price'        => 14000,
            'sell_price'        => 14400,
            'status'            => VipTransaction::STATUS_UNPAID,
            'channel'           => VipTransaction::CHANNEL_WEB,
            'payment_status'    => VipTransaction::PAY_UNPAID,
            'payment_gateway'   => VipTransaction::GATEWAY_DUITKU,
            'payment_reference' => 'ALG-IDR-EST-01-1',
            'payment_method'    => 'SP',
            'payment_group'     => VipTransaction::GROUP_QRIS,
            'payment_amount'    => 14500,
            'payment_fee'       => 100,
            'meta'              => [
                'currency_snapshot' => [
                    'country_code'        => 'MY',
                    'currency_code'       => 'MYR',
                    'currency_symbol'     => 'RM',
                    'decimals'            => 2,
                    'rate_idr_per_unit'   => 4000.0,
                    'rate_effective_at'   => '2026-12-31 10:30 WIB',
                    'rate_is_stale'       => false,
                    'idr_total_amount'    => 14500,
                    'display_total_label' => 'RM 3.63',
                ],
            ],
        ]);

        // Halaman pembayaran menampilkan Total Pembayaran resmi dalam IDR + card estimasi MYR
        $payHtml = $this->get(route('storefront.payment.show', $tx->reference))->assertOk()->getContent();
        $this->assertStringContainsString('Rp 14.500', $payHtml);
        $this->assertStringContainsString('data-currency-code="IDR"', $payHtml);
        $this->assertStringContainsString('data-role="pay-fx-estimate"', $payHtml);
        $this->assertStringContainsString('Estimasi dalam MYR', $payHtml);
        $this->assertStringContainsString('Pembayaran tetap dalam IDR', $payHtml);
        $this->assertStringContainsString('Estimasi berdasarkan kurs referensi terakhir. Nilai aktual dapat berbeda.', $payHtml);

        // Halaman Cek Transaksi menampilkan Total Pembayaran resmi dalam IDR (bukan RM)
        $invHtml = $this->get(route('storefront.invoices.search', ['reference' => $tx->reference]))->assertOk()->getContent();
        $this->assertStringContainsString('Rp 14.500', $invHtml);
    }

    public function test_indonesian_timestamp_format_local_number_format_and_indonesia_catalog_isolation(): void
    {
        $this->assertSame('31 Des 2026, 01.04 WIB', InternationalCurrency::formatEffectiveAtId('2026-12-31T01:04:43+07:00'));
        $this->assertSame('5 Jan 2026, 10.30 WIB', InternationalCurrency::formatEffectiveAtId('2026-01-05T03:30:00Z'));
        $this->assertNull(InternationalCurrency::formatEffectiveAtId(''));

        $this->assertSame('฿844,61', InternationalCurrency::formatEstimateAmount(844.61, 'TH'));
        $this->assertSame('RM3,83', InternationalCurrency::formatEstimateAmount(3.83, 'MY'));
        $this->assertSame('S$1,87', InternationalCurrency::formatEstimateAmount(1.87, 'SG'));
        $this->assertSame('¥233', InternationalCurrency::formatEstimateAmount(233.0, 'JP'));
        $this->assertSame('₩1.910', InternationalCurrency::formatEstimateAmount(1910.0, 'KR'));

        // Katalog Indonesia tidak pernah menerima checkoutEstimate meskipun kurs segar
        config(['international_payment.rate_effective_at' => Carbon::now()->subHour()->toIso8601String()]);
        InternationalCurrency::forgetLiveRatesCache();

        $catId = ServiceCategory::create([
            'kind'         => VipService::KIND_GAME,
            'name'         => 'Mobile Legends',
            'label'        => 'Mobile Legends',
            'slug'         => 'mobile-legends-id-check',
            'country_code' => null,
            'is_active'    => true,
        ]);
        VipService::create([
            'provider'              => VipService::PROVIDER_DIGIFLAZZ,
            'kind'                  => VipService::KIND_GAME,
            'country_scope'         => VipService::SCOPE_ID,
            'service_category_id'   => $catId->id,
            'code'                  => 'ml-id-86',
            'category'              => 'MOBILE LEGENDS',
            'name'                  => '86 Diamonds',
            'price_basic'           => 20000,
            'price_premium'         => 20000,
            'price_special'         => 20000,
            'status'                => 'available',
            'unlimited_stock'       => true,
            'buyer_product_status'  => true,
            'seller_product_status' => true,
            'is_active'             => true,
            'margin_type'           => 'flat',
            'margin_value'          => 500,
        ]);

        $idHtml = $this->get('/produk/mobile-legends-id-check')->assertOk()->getContent();
        preg_match('/<script type="application\/json" id="product-data">(.*?)<\/script>/s', $idHtml, $m);
        $idPayload = json_decode(trim($m[1] ?? ''), true);
        $this->assertNull($idPayload['currency']);
        $this->assertNull($idPayload['checkoutEstimate']);
    }
}
