<?php

namespace Tests\Feature;

use App\Enums\FulfillmentResultType;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Digiflazz\CustomerNoFormatter;
use App\Services\Digiflazz\DigiflazzCatalogSync;
use App\Services\Digiflazz\DigiflazzClient;
use App\Services\Fulfillment\FulfillmentMapping;
use App\Support\CatalogGroups;
use App\Support\ProgressivePricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regression test lengkap untuk katalog Paket SMS & Telpon (filter storefront: "Telpon & SMS").
 * 100% mock/SQLite :memory:, tanpa transaksi Digiflazz sungguhan.
 */
class TelponSmsCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function digiflazzRow(array $over = []): array
    {
        return array_merge([
            'product_name'          => 'Telkomsel Telepon Semua Operator 90 Menit 1 Hari',
            'category'              => 'Paket SMS & Telpon',
            'brand'                 => 'TELKOMSEL',
            'type'                  => 'Semua Operator',
            'seller_name'           => 'Seller Valid',
            'price'                 => 1500,
            'buyer_sku_code'        => 'tsel_telp_90m',
            'buyer_product_status'  => true,
            'seller_product_status' => true,
            'unlimited_stock'       => true,
            'stock'                 => 0,
            'multi'                 => true,
            'start_cut_off'         => '23:55',
            'end_cut_off'           => '00:05',
            'desc'                  => 'Telepon 90 menit semua operator 1 hari',
        ], $over);
    }

    public function test_sync_detects_all_telpon_sms_skus_and_separates_categories_from_pulsa_data(): void
    {
        config(['digiflazz.auto_activate_new_skus' => true]);

        // Kategori lama Pulsa/Data harus tetap terpisah
        $legacyTsel = ServiceCategory::create([
            'kind' => 'prepaid', 'name' => 'TELKOMSEL', 'label' => 'TELKOMSEL',
            'slug' => 'telkomsel', 'input_type' => 'phone', 'is_active' => true, 'sort_order' => 1,
        ]);
        VipService::create([
            'kind' => 'prepaid', 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $legacyTsel->id, 'code' => 'tsel10',
            'category' => 'TELKOMSEL', 'provider_category' => 'Pulsa',
            'name' => 'Telkomsel 10.000', 'price_basic' => 10200,
            'margin_type' => 'flat', 'margin_value' => 400, 'sell_price' => 10600,
            'status' => 'available', 'is_active' => true,
        ]);

        $sync = new DigiflazzCatalogSync(app(DigiflazzClient::class));
        $items = [
            $this->digiflazzRow(['buyer_sku_code' => 'tsel_telp_90m', 'brand' => 'TELKOMSEL', 'product_name' => 'Telkomsel Telepon Semua Operator 90 Menit 1 Hari', 'price' => 1500]),
            $this->digiflazzRow(['buyer_sku_code' => 'tsel_sms_5k', 'brand' => 'TELKOMSEL', 'type' => 'SMS', 'product_name' => 'Telkomsel SMS 5.000', 'price' => 6055]),
            $this->digiflazzRow(['buyer_sku_code' => 'axis_mabrur_10', 'brand' => 'AXIS', 'type' => 'Mabrur', 'product_name' => 'Axis Telepon dan SMS Mabrur 10 Hari', 'price' => 139850]),
            $this->digiflazzRow(['buyer_sku_code' => 'indosat_unl_1d', 'brand' => 'INDOSAT', 'type' => 'Unlimited', 'product_name' => 'Indosat Telepon Unlimited Sesama + 10 Menit Semua Op - 1 Hari', 'price' => 3205]),
            $this->digiflazzRow(['buyer_sku_code' => 'xl_empty', 'brand' => 'XL', 'product_name' => 'XL Nelpon Kosong', 'price' => 10000, 'seller_product_status' => false]),
            // Pastikan SKU lama ikut dalam feed agar tidak di-retire
            $this->digiflazzRow(['buyer_sku_code' => 'tsel10', 'category' => 'Pulsa', 'brand' => 'TELKOMSEL', 'type' => 'Umum', 'product_name' => 'Telkomsel 10.000', 'price' => 10200]),
        ];

        $plan = $sync->plan($items);
        $this->assertSame(5, $plan['create']);
        $stats = $sync->apply($plan);
        $this->assertSame(5, $stats['created']);

        // Pastikan kategori baru terpisah dari TELKOMSEL Pulsa
        $tselTelponCat = ServiceCategory::where('name', 'Telkomsel Telpon & SMS')->first();
        $axisTelponCat = ServiceCategory::where('name', 'AXIS Telpon & SMS')->first();
        $this->assertNotNull($tselTelponCat);
        $this->assertNotNull($axisTelponCat);
        $this->assertNotSame($legacyTsel->id, $tselTelponCat->id);
        $this->assertSame('phone', $tselTelponCat->input_type);
        $this->assertTrue($tselTelponCat->is_active);

        // SKU unavailable (seller_product_status = false) tidak aktif & tidak bisa dibeli
        $emptySku = VipService::where('code', 'xl_empty')->firstOrFail();
        $this->assertSame('empty', $emptySku->status);
        $this->assertFalse($emptySku->is_active);
        $this->assertFalse(VipService::query()->displayable()->where('code', 'xl_empty')->exists());

        // Sinkronisasi berulang bersifat idempotent
        $plan2 = $sync->plan($items);
        $this->assertSame(0, $plan2['create']);
        $stats2 = $sync->apply($plan2);
        $this->assertSame(0, $stats2['created']);
        $this->assertSame(0, $stats2['updated']);
        $this->assertSame(1, ServiceCategory::where('name', 'Telkomsel Telpon & SMS')->count());
    }

    public function test_storefront_filter_is_named_telpon_and_sms_and_never_mixes_groups(): void
    {
        $filters = CatalogGroups::filters();
        $this->assertArrayHasKey('telpon-sms', $filters);
        $this->assertSame('Telpon & SMS', $filters['telpon-sms']);

        $pulsaCat = ServiceCategory::create(['kind' => 'prepaid', 'name' => 'TELKOMSEL', 'label' => 'TELKOMSEL', 'slug' => 'telkomsel', 'input_type' => 'phone', 'is_active' => true, 'sort_order' => 1]);
        $telponCat = ServiceCategory::create(['kind' => 'prepaid', 'name' => 'Telkomsel Telpon & SMS', 'label' => 'Telkomsel Telpon & SMS', 'slug' => 'telkomsel-telpon-sms', 'input_type' => 'phone', 'is_active' => true, 'sort_order' => 2]);

        VipService::create([
            'kind' => 'prepaid', 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $pulsaCat->id, 'code' => 'pulsa10',
            'category' => 'TELKOMSEL', 'provider_category' => 'Pulsa',
            'name' => 'Telkomsel 10.000', 'price_basic' => 10200,
            'margin_type' => 'flat', 'margin_value' => 400, 'sell_price' => 10600,
            'status' => 'available', 'is_active' => true,
        ]);
        VipService::create([
            'kind' => 'prepaid', 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $telponCat->id, 'code' => 'pas10',
            'category' => 'Telkomsel Telpon & SMS', 'provider_category' => 'Paket SMS & Telpon',
            'name' => 'Telkomsel Telepon Pas 10.000', 'price_basic' => 3010,
            'margin_type' => 'flat', 'margin_value' => 100, 'sell_price' => 3110,
            'status' => 'available', 'is_active' => true,
        ]);

        $assigned = app(CatalogGroups::class)->assign(collect([$pulsaCat, $telponCat]));

        $this->assertSame(['internet-pulsa'], $assigned[$pulsaCat->id]);
        $this->assertSame(['telpon-sms'], $assigned[$telponCat->id]);
        $this->assertNotContains('internet-pulsa', $assigned[$telponCat->id]);
        $this->assertNotContains('game', $assigned[$telponCat->id]);
        $this->assertNotContains('e-wallet', $assigned[$telponCat->id]);
    }

    public function test_progressive_pricing_flat_margin_and_status_only_fulfillment(): void
    {
        config(['digiflazz.auto_activate_new_skus' => true]);

        $sync = new DigiflazzCatalogSync(app(DigiflazzClient::class));
        $items = [
            $this->digiflazzRow(['buyer_sku_code' => 'ts_small', 'price' => 3010, 'product_name' => 'Telkomsel Telepon Pas 10.000']),
            $this->digiflazzRow(['buyer_sku_code' => 'ts_mid', 'price' => 28615, 'brand' => 'TRI', 'product_name' => 'Tri Telepon 150 Menit Ke Semua Op 30 Hari']),
            $this->digiflazzRow(['buyer_sku_code' => 'ts_high', 'price' => 139850, 'brand' => 'AXIS', 'product_name' => 'Axis Telepon dan SMS Mabrur 10 Hari']),
        ];

        $sync->apply($sync->plan($items));

        foreach (['ts_small' => 3010, 'ts_mid' => 28615, 'ts_high' => 139850] as $code => $cost) {
            $svc = VipService::where('code', $code)->firstOrFail();
            $expected = ProgressivePricing::calculateSellPrice($cost, $svc->serviceCategory?->slug);

            $this->assertSame('flat', $svc->margin_type, $code);
            $this->assertSame($expected, (int) $svc->sell_price, $code);
            $this->assertSame($expected - $cost, (int) $svc->margin_value, $code);
            $this->assertGreaterThan($cost, (int) $svc->sell_price, $code);

            // Fulfillment harus STATUS_ONLY (injeksi langsung ke nomor HP, bukan voucher/token/akun)
            $spec = app(FulfillmentMapping::class)->resolve($svc);
            $this->assertSame(FulfillmentResultType::STATUS_ONLY, $spec->type, $code);

            // Validasi normalisasi nomor HP (+62 -> 08...)
            $trx = new VipTransaction([
                'kind'   => 'prepaid',
                'target' => '+62 812-3456-7890',
            ]);
            $trx->setRelation('service', $svc);
            $this->assertSame('081234567890', CustomerNoFormatter::format($trx));
        }
    }

    public function test_product_page_renders_internal_subgroups_for_telpon_sms_and_combo(): void
    {
        $cat = ServiceCategory::create([
            'kind' => 'prepaid', 'name' => 'Telkomsel Telpon & SMS', 'label' => 'Telkomsel Telpon & SMS',
            'slug' => 'telkomsel-telpon-sms', 'input_type' => 'phone', 'is_active' => true, 'sort_order' => 1,
        ]);

        VipService::create([
            'kind' => 'prepaid', 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $cat->id, 'code' => 'ts_telp',
            'category' => 'Telkomsel Telpon & SMS', 'provider_category' => 'Paket SMS & Telpon',
            'name' => 'Telkomsel Telepon Semua Operator 90 Menit 1 Hari', 'price_basic' => 1500,
            'margin_type' => 'flat', 'margin_value' => 100, 'sell_price' => 1600,
            'status' => 'available', 'is_active' => true,
        ]);
        VipService::create([
            'kind' => 'prepaid', 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $cat->id, 'code' => 'ts_sms',
            'category' => 'Telkomsel Telpon & SMS', 'provider_category' => 'Paket SMS & Telpon',
            'name' => 'Telkomsel SMS 5.000', 'price_basic' => 6055,
            'margin_type' => 'flat', 'margin_value' => 245, 'sell_price' => 6300,
            'status' => 'available', 'is_active' => true,
        ]);
        VipService::create([
            'kind' => 'prepaid', 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $cat->id, 'code' => 'ts_combo',
            'category' => 'Telkomsel Telpon & SMS', 'provider_category' => 'Paket SMS & Telpon',
            'name' => 'Telkomsel Telepon 300 Menit + 1000 SMS Sesama 30 Hari', 'price_basic' => 95000,
            'margin_type' => 'flat', 'margin_value' => 2400, 'sell_price' => 97400,
            'status' => 'available', 'is_active' => true,
        ]);
        // Produk inactive tidak boleh muncul di payload halaman produk
        VipService::create([
            'kind' => 'prepaid', 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $cat->id, 'code' => 'ts_off',
            'category' => 'Telkomsel Telpon & SMS', 'provider_category' => 'Paket SMS & Telpon',
            'name' => 'Telkomsel Nonaktif 99.000', 'price_basic' => 99000,
            'margin_type' => 'flat', 'margin_value' => 2500, 'sell_price' => 101500,
            'status' => 'empty', 'is_active' => false,
        ]);

        $res = $this->get('/produk/telkomsel-telpon-sms')->assertOk();
        $html = $res->getContent();

        $this->assertStringContainsString('Paket Telpon', $html);
        $this->assertStringContainsString('Paket SMS', $html);
        $this->assertTrue(
            str_contains($html, 'Paket SMS & Telpon')
            || str_contains($html, 'Paket SMS &amp; Telpon')
            || str_contains($html, 'Paket SMS \u0026 Telpon'),
            'Sub-grup Paket SMS & Telpon harus dirender pada payload halaman produk.'
        );
        $this->assertStringNotContainsString('Telkomsel Nonaktif 99.000', $html);
    }
}
