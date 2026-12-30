<?php

namespace Tests\Feature;

use App\Models\PaymentSetting;
use App\Models\ServiceCategory;
use App\Models\ServiceCountryMapping;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Support\InternationalCurrency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Strict Country Currency Isolation Regression Suite (6 Negara: ID, MY, TH, SG, JP, KR).
 *
 * Memastikan:
 * 1. Setiap negara hanya menampilkan mata uangnya sendiri di produk, pembayaran, dan invoice.
 * 2. Tidak ada nominal Rupiah / "Tagihan Gateway (IDR)" / "Tagihan Final Duitku (IDR)" di UI pembayaran internasional.
 * 3. Nominal IDR backend (payment_amount, sell_price, payment_fee, currency_snapshot.idr_total_amount) tetap utuh & konsisten.
 * 4. Order lama mempertahankan snapshot mata uangnya meski user mengganti negara di navbar.
 * 5. Katalog & checkout Indonesia tetap 100% IDR tanpa kebocoran mata uang asing.
 */
class StrictCountryCurrencyIsolationTest extends TestCase
{
    use RefreshDatabase;

    private const COUNTRY_CURRENCIES = [
        'ID' => ['code' => 'IDR', 'symbol' => 'Rp'],
        'MY' => ['code' => 'MYR', 'symbol' => 'RM'],
        'TH' => ['code' => 'THB', 'symbol' => '฿'],
        'SG' => ['code' => 'SGD', 'symbol' => 'S$'],
        'JP' => ['code' => 'JPY', 'symbol' => '¥'],
        'KR' => ['code' => 'KRW', 'symbol' => '₩'],
    ];

    public function test_strict_currency_isolation_across_all_six_countries_on_product_payment_and_invoice_pages(): void
    {
        config([
            'digiflazz.enabled' => true,
            'international_payment.cross_border_qris.enabled' => false,
        ]);
        PaymentSetting::current();

        $mlId = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => null, 'name' => 'MOBILE LEGENDS',
            'provider_brand' => 'MOBILE LEGENDS', 'label' => 'Mobile Legends', 'slug' => 'mobile-legends',
            'input_type' => 'game_id_zone', 'is_active' => true,
        ]);
        $mlSku = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $mlId->id, 'code' => 'ml-iso-86', 'category' => 'MOBILE LEGENDS',
            'provider_category' => 'Games', 'country_scope' => VipService::SCOPE_ID,
            'name' => 'MLBB 86 Diamonds', 'price_basic' => 20000, 'margin_type' => 'flat',
            'margin_value' => 500, 'sell_price' => 20500, 'status' => 'available', 'is_active' => true,
        ]);

        foreach (self::COUNTRY_CURRENCIES as $country => $spec) {
            // 1) Ganti negara aktif di navbar
            $this->postJson('/preferensi-negara', ['country' => $country])->assertOk();

            // 2) Verifikasi payload produk hanya membawa mata uang negara aktif
            $prodHtml = $this->get('/produk/mobile-legends')->assertOk()->getContent();
            preg_match('/<script type="application\/json" id="product-data">(.*?)<\/script>/s', $prodHtml, $m);
            $this->assertNotEmpty($m[1] ?? '', "product-data hilang untuk {$country}");
            $detail = json_decode($m[1], true);

            if ($country === 'ID') {
                $this->assertNull($detail['currency'], 'ID harus memiliki currency=null (IDR penuh)');
                $this->assertNull($detail['paymentDisclaimer']);
            } else {
                $this->assertSame($spec['code'], $detail['currency']['code']);
                $this->assertSame($spec['symbol'], $detail['currency']['symbol']);
                $this->assertNull($detail['paymentDisclaimer']);
            }

            // 3) Buat transaksi dengan snapshot terkunci untuk negara ini (backend tetap IDR 20650)
            $snap = $country === 'ID' ? null : InternationalCurrency::buildOrderSnapshot($country, 20500, 150, 20650);
            $tx = VipTransaction::create([
                'reference'            => "ALG-ISO-{$country}-001",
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
                'meta'                 => array_filter([
                    'catalog_country_code' => $country === 'ID' ? null : $country,
                    'checkout_url'         => "https://sandbox.duitku.com/qr/iso-{$country}",
                    'currency_snapshot'    => $snap,
                ]),
            ]);

            // Backend IDR wajib tetap utuh
            $this->assertSame(20650, (int) $tx->payment_amount);
            if ($snap !== null) {
                $this->assertSame(20650, (int) $snap['idr_total_amount']);
            }

            // 4) Verifikasi halaman pembayaran (bagian <main> saja agar navbar dropdown 6 negara tidak ikut dihitung)
            $payHtml = $this->get('/pembayaran/' . $tx->reference)->assertOk()->getContent();
            preg_match('/<main\b[^>]*>(.*?)<\/main>/s', $payHtml, $mainMatch);
            $payMain = (string) ($mainMatch[1] ?? '');
            $this->assertNotSame('', $payMain);

            // Verifikasi simbol mata uang aktif tampil & simbol negara lain TIDAK bocor
            $expectedLabel = $country === 'ID' ? 'Rp 20.650' : $snap['display_total_label'];
            $this->assertStringContainsString($expectedLabel, $payMain, "Label total {$country} tidak tampil di halaman pembayaran");
            $this->assertStringContainsString("https://sandbox.duitku.com/qr/iso-{$country}", $payMain, 'QRIS Duitku asli harus tetap utuh');

            foreach (self::COUNTRY_CURRENCIES as $otherCountry => $otherSpec) {
                if ($otherCountry === $country) {
                    continue;
                }
                $this->assertStringNotContainsString(
                    $otherSpec['symbol'] . ' ',
                    $payMain,
                    "Kebocoran simbol {$otherSpec['symbol']} ({$otherCountry}) pada halaman pembayaran negara {$country}!"
                );
            }

            if ($country !== 'ID') {
                $this->assertStringNotContainsString('Tagihan Final Duitku (IDR)', $payMain);
                $this->assertStringNotContainsString('Tagihan Gateway (IDR)', $payMain);
                $this->assertStringNotContainsString('Rupiah', $payMain);
            }

            // 5) Verifikasi halaman invoice publik (/invoices/cari) juga mematuhi isolasi mata uang terkunci
            $invHtml = $this->get('/invoices/cari?reference=' . $tx->reference)->assertOk()->getContent();
            preg_match('/<main\b[^>]*>(.*?)<\/main>/s', $invHtml, $invMainMatch);
            $invMain = (string) ($invMainMatch[1] ?? $invHtml);
            $this->assertStringContainsString($expectedLabel, $invMain, "Invoice {$country} harus menampilkan {$expectedLabel}");
            if ($country !== 'ID') {
                $this->assertStringNotContainsString('Rp 20.650', $invMain, "Invoice {$country} membocorkan Rp 20.650!");
            }
        }
    }

    public function test_existing_order_keeps_its_locked_currency_snapshot_even_after_user_switches_navbar_country(): void
    {
        $dfMy = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'MY', 'name' => 'Delta Force Garena (Malaysia)',
            'provider_brand' => 'Delta Force', 'label' => 'Delta Force Garena (Malaysia)', 'slug' => 'delta-force-garena-malaysia',
            'input_type' => 'game_id', 'is_active' => true,
        ]);
        $dfSku = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $dfMy->id, 'code' => 'pre-lock-my', 'category' => 'Delta Force Garena (Malaysia)',
            'provider_category' => 'Games', 'provider_type' => 'Malaysia', 'country_scope' => VipService::SCOPE_INTL,
            'name' => 'Delta Force 62 Coins MY', 'price_basic' => 16863, 'margin_type' => 'flat',
            'margin_value' => 537, 'sell_price' => 17400, 'status' => 'available', 'is_active' => true,
        ]);
        ServiceCountryMapping::create([
            'service_category_id' => $dfMy->id, 'vip_service_id' => $dfSku->id,
            'country_code' => 'MY', 'region_badge' => 'Malaysia', 'is_active' => true,
        ]);

        $snapMy = InternationalCurrency::buildOrderSnapshot('MY', 17400, 122, 17522);
        $tx = VipTransaction::create([
            'reference'            => 'ALG-LOCK-MY-999',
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
                'checkout_url'         => 'https://sandbox.duitku.com/qr/lock-999',
                'currency_snapshot'    => $snapMy,
            ],
        ]);

        // User ganti negara di navbar ke JP lalu ke ID setelah order dibuat
        foreach (['JP', 'KR', 'ID'] as $newCountry) {
            $this->postJson('/preferensi-negara', ['country' => $newCountry])->assertOk();

            $payHtml = $this->get('/pembayaran/' . $tx->reference)->assertOk()->getContent();
            preg_match('/<main\b[^>]*>(.*?)<\/main>/s', $payHtml, $m);
            $payMain = (string) ($m[1] ?? '');

            $this->assertStringContainsString($snapMy['display_total_label'], $payMain);
            $this->assertStringNotContainsString('¥ ', $payMain);
            $this->assertStringNotContainsString('₩ ', $payMain);
            $this->assertStringNotContainsString('Rp ', $payMain);
        }
    }
}
