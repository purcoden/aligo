<?php

namespace Tests\Feature;

use App\Enums\FulfillmentResultType;
use App\Models\ManualTransferAccount;
use App\Models\PaymentSetting;
use App\Models\ServiceCategory;
use App\Models\ServiceCountryMapping;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Digiflazz\CustomerNoFormatter;
use App\Services\Digiflazz\DigiflazzCatalogSync;
use App\Services\Digiflazz\DigiflazzClient;
use App\Services\Digiflazz\DigiflazzFulfillmentService;
use App\Services\Fulfillment\FulfillmentMapping;
use App\Support\ProgressivePricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/**
 * Regression & Hardening Test Suite Fondasi Teknis Katalog Internasional ALIGO:
 * 1. Multi-country shared SKU (tanpa duplikasi & tanpa fallback liar saat mapping OFF).
 * 2. Isolasi ketat SKU Indonesia vs Internasional (storefront, search, lowestPrice, ribbon).
 * 3. Sinkronisasi Digiflazz idempotent berulang (mapping negara, category, country_scope utuh).
 * 4. SKU OFF & SKU internasional baru non-whitelist tidak pernah auto-aktif / masuk kategori ID.
 * 5. Checkout Delta Force Garena (MY) game_id, secondary-country Global SKU, & anti-tampering.
 * 6. Fulfillment STATUS_ONLY, CustomerNoFormatter, max_price, & callback webhook idempoten.
 * 7. Preservasi kategori lama Indonesia Game & Prepaid.
 */
class InternationalCatalogHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function makeDigiflazzRow(array $overrides = []): array
    {
        return array_merge([
            'product_name'          => 'Mobile Legends 86 Diamonds',
            'category'              => 'Games',
            'brand'                 => 'MOBILE LEGENDS',
            'type'                  => 'Umum',
            'seller_name'           => 'SellerID',
            'price'                 => 20000,
            'buyer_sku_code'        => 'ml-id-86',
            'buyer_product_status'  => true,
            'seller_product_status' => true,
            'unlimited_stock'       => true,
            'stock'                 => 0,
            'multi'                 => true,
            'start_cut_off'         => '23:55',
            'end_cut_off'           => '00:05',
            'desc'                  => 'Direct top-up',
        ], $overrides);
    }

    private function seedManualAccount(): ManualTransferAccount
    {
        PaymentSetting::current();

        return ManualTransferAccount::create([
            'bank_code'      => 'bca',
            'bank_name'      => 'BCA',
            'account_number' => '1234567890',
            'account_holder' => 'PT ALIGO TEST',
            'is_active'      => true,
            'sort_order'     => 1,
        ]);
    }

    public function test_shared_global_sku_isolation_and_no_fallback_when_mapping_disabled(): void
    {
        config(['digiflazz.enabled' => true]);

        $pubgId = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => null, 'name' => 'PUBG MOBILE',
            'provider_brand' => 'PUBG MOBILE', 'label' => 'PUBG Mobile', 'slug' => 'pubg-mobile',
            'input_type' => 'game_id', 'is_active' => true,
        ]);
        $pubgMy = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'MY', 'name' => 'PUBG Mobile (Malaysia)',
            'provider_brand' => 'PUBG MOBILE', 'label' => 'PUBG Mobile (Malaysia)', 'slug' => 'pubg-mobile-malaysia',
            'input_type' => 'game_id', 'is_active' => true,
        ]);
        $pubgSg = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'SG', 'name' => 'PUBG Mobile (Singapore)',
            'provider_brand' => 'PUBG MOBILE', 'label' => 'PUBG Mobile (Singapore)', 'slug' => 'pubg-mobile-singapore',
            'input_type' => 'game_id', 'is_active' => true,
        ]);

        // SKU Indonesia
        $idSku = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $pubgId->id, 'code' => 'pubg-id-60', 'category' => 'PUBG MOBILE',
            'provider_category' => 'Games', 'provider_type' => 'Indonesia', 'country_scope' => VipService::SCOPE_ID,
            'name' => 'PUBG 60 UC Indonesia', 'price_basic' => 14000, 'margin_type' => 'flat',
            'margin_value' => 500, 'sell_price' => 14500, 'status' => 'available', 'is_active' => true,
        ]);

        // 1 SKU Global dipetakan ke MY dan SG (primary_cat = MY, secondary = SG)
        $gblSku = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $pubgMy->id, 'code' => 'pubg-gbl-60', 'category' => 'PUBG Mobile (Malaysia)',
            'provider_category' => 'Games', 'provider_type' => 'Global', 'country_scope' => VipService::SCOPE_INTL,
            'name' => 'PUBG 60 UC Global', 'price_basic' => 14500, 'margin_type' => 'flat',
            'margin_value' => 400, 'sell_price' => ProgressivePricing::calculateSellPrice(14500, 'pubg-mobile-malaysia'),
            'status' => 'available', 'is_active' => true,
        ]);

        $mapMy = ServiceCountryMapping::create([
            'service_category_id' => $pubgMy->id, 'vip_service_id' => $gblSku->id,
            'country_code' => 'MY', 'region_badge' => 'Malaysia', 'is_active' => true,
        ]);
        ServiceCountryMapping::create([
            'service_category_id' => $pubgSg->id, 'vip_service_id' => $gblSku->id,
            'country_code' => 'SG', 'region_badge' => 'Singapore', 'is_active' => true,
        ]);

        // Kedua negara tampil dan menampilkan SKU Global (id = $gblSku->id), tanpa SKU ID ($idSku->id)
        $this->get('/produk/pubg-mobile-malaysia')->assertOk()->assertSee('"id":' . $gblSku->id, false)->assertDontSee('"id":' . $idSku->id, false);
        $this->get('/produk/pubg-mobile-singapore')->assertOk()->assertSee('"id":' . $gblSku->id, false)->assertDontSee('"id":' . $idSku->id, false);
        // Indonesia tidak bocor SKU Global
        $this->get('/produk/pubg-mobile')->assertOk()->assertSee('"id":' . $idSku->id, false)->assertDontSee('"id":' . $gblSku->id, false);

        // Jika mapping MY dinonaktifkan, kategori MY TIDAK boleh fallback ke services() meskipun service_category_id menunjuk ke MY!
        $mapMy->update(['is_active' => false]);
        $this->get('/produk/pubg-mobile-malaysia')->assertNotFound();
        $this->assertFalse(ServiceCategory::query()->storefront()->whereKey($pubgMy->id)->exists());
        // SG tetap hidup dan tidak terpengaruh!
        $this->get('/produk/pubg-mobile-singapore')->assertOk()->assertSee('"id":' . $gblSku->id, false);
        $this->assertTrue(ServiceCategory::query()->storefront()->whereKey($pubgSg->id)->exists());

        // Coba injeksi SKU ID ke mapping SG: tidak boleh bocor karena country_scope != INTL
        ServiceCountryMapping::create([
            'service_category_id' => $pubgSg->id, 'vip_service_id' => $idSku->id,
            'country_code' => 'SG', 'region_badge' => 'Singapore', 'is_active' => true,
        ]);
        $this->get('/produk/pubg-mobile-singapore')->assertOk()->assertDontSee('"id":' . $idSku->id, false);
    }

    public function test_digiflazz_sync_is_idempotent_preserves_country_mappings_and_isolates_off_and_unwhitelisted_intl_skus(): void
    {
        config([
            'digiflazz.auto_activate_new_skus' => true, // uji worst-case: bahkan jika true, SKU INTL baru tetap HARUS OFF!
            'digiflazz.sync_min_ratio'         => 0.1,
        ]);

        // Seed kategori Indonesia (Game + Prepaid) dan kategori Internasional (Delta Force Garena MY + MLBB MY/JP)
        $mlIdCat = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => null, 'name' => 'MOBILE LEGENDS',
            'provider_brand' => 'MOBILE LEGENDS', 'label' => 'Mobile Legends', 'slug' => 'mobile-legends',
            'input_type' => 'game_id_zone', 'is_active' => true,
        ]);
        $plnCat = ServiceCategory::create([
            'kind' => VipService::KIND_PREPAID, 'country_code' => null, 'name' => 'PLN',
            'provider_brand' => 'PLN', 'label' => 'PLN', 'slug' => 'pln',
            'input_type' => 'pln', 'is_active' => true,
        ]);
        $dfMyCat = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'MY', 'name' => 'Delta Force Garena (Malaysia)',
            'provider_brand' => 'Delta Force', 'label' => 'Delta Force Garena (Malaysia)', 'slug' => 'delta-force-garena-malaysia',
            'input_type' => 'game_id', 'is_active' => true,
        ]);
        $mlThCat = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'TH', 'name' => 'Mobile Legends (Thailand)',
            'provider_brand' => 'MOBILE LEGENDS', 'label' => 'Mobile Legends (Thailand)', 'slug' => 'mobile-legends-thailand',
            'input_type' => 'game_id_zone', 'is_active' => true,
        ]);
        $mlJpCat = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'JP', 'name' => 'Mobile Legends (Japan)',
            'provider_brand' => 'MOBILE LEGENDS', 'label' => 'Mobile Legends (Japan)', 'slug' => 'mobile-legends-japan',
            'input_type' => 'game_id_zone', 'is_active' => true,
        ]);

        // Existing Indonesia Game + Prepaid SKUs
        $mlIdSku = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $mlIdCat->id, 'code' => 'ml-id-86', 'category' => 'MOBILE LEGENDS',
            'provider_category' => 'Games', 'provider_type' => 'Umum', 'country_scope' => VipService::SCOPE_ID,
            'name' => 'Mobile Legends 86 Diamonds', 'price_basic' => 20000, 'margin_type' => 'flat',
            'margin_value' => 500, 'sell_price' => 20500, 'status' => 'available', 'is_active' => true,
        ]);
        $plnSku = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_PREPAID,
            'service_category_id' => $plnCat->id, 'code' => 'pln-20', 'category' => 'PLN',
            'provider_category' => 'PLN', 'provider_type' => 'Umum', 'country_scope' => VipService::SCOPE_ID,
            'name' => 'PLN 20.000', 'price_basic' => 20100, 'margin_type' => 'flat',
            'margin_value' => 900, 'sell_price' => 21000, 'status' => 'available', 'is_active' => true,
        ]);

        // Existing International SKUs (whitelisted)
        $dfMySku = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $dfMyCat->id, 'code' => 'pre37636779', 'category' => 'Delta Force Garena (Malaysia)',
            'provider_category' => 'Games', 'provider_type' => 'Malaysia', 'country_scope' => VipService::SCOPE_INTL,
            'name' => 'Delta Force - 19 (18+1) Delta Coins - Garena (MY)', 'price_basic' => 4922, 'margin_type' => 'flat',
            'margin_value' => 108, 'sell_price' => 5030, 'status' => 'available', 'is_active' => true,
        ]);
        ServiceCountryMapping::create([
            'service_category_id' => $dfMyCat->id, 'vip_service_id' => $dfMySku->id,
            'country_code' => 'MY', 'region_badge' => 'Malaysia', 'is_active' => true,
        ]);

        $mlGblSku = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $mlThCat->id, 'code' => 'ml-gbl-86', 'category' => 'Mobile Legends (Thailand)',
            'provider_category' => 'Games', 'provider_type' => 'Global', 'country_scope' => VipService::SCOPE_INTL,
            'name' => 'MLBB 86 Diamonds Global', 'price_basic' => 21000, 'margin_type' => 'flat',
            'margin_value' => 800, 'sell_price' => 21800, 'status' => 'available', 'is_active' => true,
        ]);
        ServiceCountryMapping::create(['service_category_id' => $mlThCat->id, 'vip_service_id' => $mlGblSku->id, 'country_code' => 'TH', 'region_badge' => 'Thailand', 'is_active' => true]);
        ServiceCountryMapping::create(['service_category_id' => $mlJpCat->id, 'vip_service_id' => $mlGblSku->id, 'country_code' => 'JP', 'region_badge' => 'Japan', 'is_active' => true]);

        // Payload Digiflazz saat sync live:
        // - ml-id-86 (ID game existing)
        // - pln-20 (Prepaid existing)
        // - pre37636779 (INTL existing, harga modal naik 4922 -> 5100)
        // - ml-gbl-86 (INTL Global existing, mapped ke TH & JP)
        // - new-intl-my-unwhitelisted (INTL BARU Malaysia, belum di whitelist)
        // - new-off-sku (SKU OFF buyer_product_status = false)
        $payload = [
            $this->makeDigiflazzRow(['buyer_sku_code' => 'ml-id-86', 'price' => 20000]),
            $this->makeDigiflazzRow([
                'buyer_sku_code' => 'pln-20', 'product_name' => 'PLN 20.000',
                'category' => 'PLN', 'brand' => 'PLN', 'type' => 'Umum', 'price' => 20100,
            ]),
            $this->makeDigiflazzRow([
                'buyer_sku_code' => 'pre37636779', 'product_name' => 'Delta Force 19 Coins MY',
                'brand' => 'Delta Force', 'type' => 'Malaysia', 'price' => 5100, 'seller_name' => 'PT***',
            ]),
            $this->makeDigiflazzRow([
                'buyer_sku_code' => 'ml-gbl-86', 'product_name' => 'MLBB 86 Diamonds Global',
                'brand' => 'MOBILE LEGENDS', 'type' => 'Global', 'price' => 21000,
            ]),
            $this->makeDigiflazzRow([
                'buyer_sku_code' => 'new-intl-my-unwhitelisted', 'product_name' => 'Mobile Legends 500 Diamonds MY',
                'brand' => 'MOBILE LEGENDS', 'type' => 'Malaysia', 'price' => 110000,
            ]),
            $this->makeDigiflazzRow([
                'buyer_sku_code' => 'new-off-sku', 'product_name' => 'Mobile Legends 1000 Diamonds OFF',
                'brand' => 'MOBILE LEGENDS', 'type' => 'Umum', 'price' => 200000,
                'buyer_product_status' => false,
            ]),
        ];

        $sync = new DigiflazzCatalogSync(Mockery::mock(DigiflazzClient::class));

        // Run #1
        $plan1 = $sync->plan($payload);
        $stats1 = $sync->apply($plan1);
        $this->assertSame(2, $stats1['created']);

        // Run #2 (idempotent rerun dengan payload identik)
        $plan2 = $sync->plan($payload);
        $stats2 = $sync->apply($plan2);
        $this->assertSame(0, $stats2['created']);
        $this->assertSame(0, $stats2['updated']);

        // 1) Mapping negara tetap utuh (3 baris aktif: DF MY, ML TH, ML JP)
        $this->assertSame(3, ServiceCountryMapping::where('is_active', true)->count());

        // 2) Existing INTL SKUs tidak tertimpa ke kategori Indonesia, country_scope tetap INTL, harga ikut ProgressivePricing
        $dfMySku->refresh();
        $this->assertSame(VipService::SCOPE_INTL, $dfMySku->country_scope);
        $this->assertSame($dfMyCat->id, $dfMySku->service_category_id);
        $this->assertSame('Delta Force Garena (Malaysia)', $dfMySku->category);
        $this->assertSame(5100, $dfMySku->price_basic);
        $this->assertSame('flat', $dfMySku->margin_type);
        $this->assertSame(ProgressivePricing::calculateSellPrice(5100, 'delta-force-garena-malaysia'), $dfMySku->sell_price);

        $mlGblSku->refresh();
        $this->assertSame(VipService::SCOPE_INTL, $mlGblSku->country_scope);
        $this->assertSame($mlThCat->id, $mlGblSku->service_category_id);
        $this->assertSame('Mobile Legends (Thailand)', $mlGblSku->category);

        // 3) SKU internasional baru yang belum whitelist: WAJIB is_active=false, country_scope=INTL, service_category_id=null
        $newIntl = VipService::where('code', 'new-intl-my-unwhitelisted')->firstOrFail();
        $this->assertFalse($newIntl->is_active);
        $this->assertSame(VipService::SCOPE_INTL, $newIntl->country_scope);
        $this->assertNull($newIntl->service_category_id);
        $this->assertSame('intl_whitelist_required', data_get($newIntl->meta, 'manual_deactivated'));
        $this->assertSame(0, ServiceCountryMapping::where('vip_service_id', $newIntl->id)->count());

        // 4) SKU OFF (buyer_product_status = false): WAJIB is_active=false, status=empty
        $newOff = VipService::where('code', 'new-off-sku')->firstOrFail();
        $this->assertFalse($newOff->is_active);
        $this->assertSame('empty', $newOff->status);

        // 5) Kategori lama Indonesia Game & Prepaid tetap utuh
        $mlIdSku->refresh();
        $plnSku->refresh();
        $this->assertSame($mlIdCat->id, $mlIdSku->service_category_id);
        $this->assertSame(VipService::SCOPE_ID, $mlIdSku->country_scope);
        $this->assertSame($plnCat->id, $plnSku->service_category_id);
        $this->assertSame(VipService::SCOPE_ID, $plnSku->country_scope);
    }

    public function test_checkout_delta_force_garena_my_and_secondary_country_global_sku_and_anti_tampering(): void
    {
        config([
            'digiflazz.enabled'             => true,
            'digiflazz.fulfillment_enabled' => true,
            'vip_reseller.enabled'          => false,
        ]);

        $account = $this->seedManualAccount();

        $dfId = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => null, 'name' => 'Delta Force',
            'provider_brand' => 'Delta Force', 'label' => 'Delta Force', 'slug' => 'delta-force',
            'input_type' => 'game_id', 'is_active' => true,
        ]);
        $dfMy = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'MY', 'name' => 'Delta Force Garena (Malaysia)',
            'provider_brand' => 'Delta Force', 'label' => 'Delta Force Garena (Malaysia)', 'slug' => 'delta-force-garena-malaysia',
            'input_type' => 'game_id', 'is_active' => true,
        ]);
        $pubgMy = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'MY', 'name' => 'PUBG Mobile (Malaysia)',
            'provider_brand' => 'PUBG MOBILE', 'label' => 'PUBG Mobile (Malaysia)', 'slug' => 'pubg-mobile-malaysia',
            'input_type' => 'game_id', 'is_active' => false, // PRIMARY country nonaktif!
        ]);
        $pubgSg = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'SG', 'name' => 'PUBG Mobile (Singapore)',
            'provider_brand' => 'PUBG MOBILE', 'label' => 'PUBG Mobile (Singapore)', 'slug' => 'pubg-mobile-singapore',
            'input_type' => 'game_id', 'is_active' => true, // SECONDARY country aktif!
        ]);

        $dfIdSku = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $dfId->id, 'code' => 'df-id-19', 'category' => 'Delta Force',
            'provider_category' => 'Games', 'provider_type' => 'Umum', 'country_scope' => VipService::SCOPE_ID,
            'name' => 'Delta Force 19 Coins ID', 'price_basic' => 4500, 'margin_type' => 'flat',
            'margin_value' => 200, 'sell_price' => 4700, 'status' => 'available', 'is_active' => true,
            'unlimited_stock' => true,
        ]);

        $dfMySku = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $dfMy->id, 'code' => 'pre37636779', 'category' => 'Delta Force Garena (Malaysia)',
            'provider_category' => 'Games', 'provider_type' => 'Malaysia', 'country_scope' => VipService::SCOPE_INTL,
            'name' => 'Delta Force - 19 (18+1) Delta Coins - Garena (MY)', 'price_basic' => 4922, 'margin_type' => 'flat',
            'margin_value' => 108, 'sell_price' => 5030, 'status' => 'available', 'is_active' => true,
            'unlimited_stock' => true,
        ]);
        ServiceCountryMapping::create([
            'service_category_id' => $dfMy->id, 'vip_service_id' => $dfMySku->id,
            'country_code' => 'MY', 'region_badge' => 'Malaysia', 'is_active' => true,
        ]);

        $pubgGblSku = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $pubgMy->id, 'code' => 'pubg-gbl-60', 'category' => 'PUBG Mobile (Malaysia)',
            'provider_category' => 'Games', 'provider_type' => 'Global', 'country_scope' => VipService::SCOPE_INTL,
            'name' => 'PUBG Mobile 60 UC', 'price_basic' => 14500, 'margin_type' => 'flat',
            'margin_value' => 400, 'sell_price' => 14900, 'status' => 'available', 'is_active' => true,
            'unlimited_stock' => true,
        ]);
        ServiceCountryMapping::create(['service_category_id' => $pubgMy->id, 'vip_service_id' => $pubgGblSku->id, 'country_code' => 'MY', 'region_badge' => 'Malaysia', 'is_active' => true]);
        ServiceCountryMapping::create(['service_category_id' => $pubgSg->id, 'vip_service_id' => $pubgGblSku->id, 'country_code' => 'SG', 'region_badge' => 'Singapore', 'is_active' => true]);

        // 1) Checkout sah Delta Force Garena (Malaysia) dengan game_id
        $resDf = $this->postJson('/checkout', [
            'service_id'                 => $dfMySku->id,
            'category_slug'              => 'delta-force-garena-malaysia',
            'country_code'               => 'MY',
            'target'                     => '9876543210',
            'name'                       => 'Budi Santoso',
            'email'                      => 'budi.df@example.com',
            'phone'                      => '081234567890',
            'payment_group'              => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel'            => 'manual',
            'manual_transfer_account_id' => $account->id,
            'terms_accepted'             => true,
        ]);
        $resDf->assertCreated();
        $txDf = VipTransaction::where('reference', $resDf->json('data.reference'))->firstOrFail();
        $this->assertSame(5000, $txDf->sell_price); // 4926 + Rp70 = 4996 -> ceil10 = 5000
        $this->assertSame('MY', data_get($txDf->meta, 'catalog_country_code'));
        $this->assertSame('delta-force-garena-malaysia', data_get($txDf->meta, 'catalog_category_slug'));
        $this->assertSame('9876543210', CustomerNoFormatter::format($txDf));

        // 2) Checkout sah secondary country (PUBG SG) walau primary category (PUBG MY) is_active = false
        $resSg = $this->postJson('/checkout', [
            'service_id'                 => $pubgGblSku->id,
            'category_slug'              => 'pubg-mobile-singapore',
            'country_code'               => 'SG',
            'target'                     => '5123456789',
            'name'                       => 'Siti Rahma',
            'email'                      => 'siti.sg@example.com',
            'phone'                      => '081298765432',
            'payment_group'              => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel'            => 'manual',
            'manual_transfer_account_id' => $account->id,
            'terms_accepted'             => true,
        ]);
        $resSg->assertCreated();
        $txSg = VipTransaction::where('reference', $resSg->json('data.reference'))->firstOrFail();
        $this->assertSame('SG', data_get($txSg->meta, 'catalog_country_code'));
        $this->assertSame('pubg-mobile-singapore', data_get($txSg->meta, 'catalog_category_slug'));

        // 3) Anti-tampering: kirim service_id Indonesia lewat halaman Malaysia -> DITOLAK 422
        $this->postJson('/checkout', [
            'service_id'                 => $dfIdSku->id,
            'category_slug'              => 'delta-force-garena-malaysia',
            'country_code'               => 'MY',
            'target'                     => '9876543210',
            'name'                       => 'Tamper User',
            'email'                      => 'tamper1@example.com',
            'phone'                      => '081200000001',
            'payment_group'              => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel'            => 'manual',
            'manual_transfer_account_id' => $account->id,
            'terms_accepted'             => true,
        ])->assertStatus(422);

        // 4) Anti-tampering: kirim country_code mismatch (TH untuk kategori MY) -> DITOLAK 422
        $this->postJson('/checkout', [
            'service_id'                 => $dfMySku->id,
            'category_slug'              => 'delta-force-garena-malaysia',
            'country_code'               => 'TH',
            'target'                     => '9876543210',
            'name'                       => 'Tamper User',
            'email'                      => 'tamper2@example.com',
            'phone'                      => '081200000002',
            'payment_group'              => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel'            => 'manual',
            'manual_transfer_account_id' => $account->id,
            'terms_accepted'             => true,
        ])->assertStatus(422);

        // 5) Anti-tampering: manipulasi expected_price lebih rendah -> DITOLAK 422
        $this->postJson('/checkout', [
            'service_id'                 => $dfMySku->id,
            'category_slug'              => 'delta-force-garena-malaysia',
            'country_code'               => 'MY',
            'target'                     => '9876543210',
            'expected_price'             => 100,
            'name'                       => 'Tamper Price',
            'email'                      => 'tamper3@example.com',
            'phone'                      => '081200000003',
            'payment_group'              => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel'            => 'manual',
            'manual_transfer_account_id' => $account->id,
            'terms_accepted'             => true,
        ])->assertStatus(422);
    }

    public function test_delta_force_garena_my_fulfillment_status_only_and_idempotent_digiflazz_webhook(): void
    {
        config([
            'digiflazz.enabled'             => true,
            'digiflazz.fulfillment_enabled' => true,
            'digiflazz.webhook_secret'      => 'test-secret-aligo-intl',
        ]);

        $dfMy = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'MY', 'name' => 'Delta Force Garena (Malaysia)',
            'provider_brand' => 'Delta Force', 'label' => 'Delta Force Garena (Malaysia)', 'slug' => 'delta-force-garena-malaysia',
            'input_type' => 'game_id', 'is_active' => true,
        ]);

        $dfMySku = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $dfMy->id, 'code' => 'pre37636779', 'category' => 'Delta Force Garena (Malaysia)',
            'provider_category' => 'Games', 'provider_type' => 'Malaysia', 'country_scope' => VipService::SCOPE_INTL,
            'name' => 'Delta Force - 19 (18+1) Delta Coins - Garena (MY)', 'price_basic' => 4922, 'margin_type' => 'flat',
            'margin_value' => 108, 'sell_price' => 5030, 'status' => 'available', 'is_active' => true,
            'unlimited_stock' => true,
        ]);

        // Verifikasi FulfillmentMapping = STATUS_ONLY
        $this->assertSame(FulfillmentResultType::STATUS_ONLY, app(FulfillmentMapping::class)->resolve($dfMySku)->type);

        $tx = VipTransaction::create([
            'reference'       => 'ALG-INTL-DFMY-001',
            'kind'            => VipService::KIND_GAME,
            'provider'        => VipService::PROVIDER_DIGIFLAZZ,
            'vip_service_id'  => $dfMySku->id,
            'service_code'    => $dfMySku->code,
            'service_name'    => $dfMySku->name,
            'target'          => '8877665544',
            'quantity'        => 1,
            'cost_price'      => 4922,
            'sell_price'      => 5030,
            'margin_snapshot' => 108,
            'status'          => VipTransaction::STATUS_PENDING,
            'payment_status'  => VipTransaction::PAY_PAID,
            'channel'         => VipTransaction::CHANNEL_WEB,
            'customer_name'   => 'Test Buyer',
            'customer_email'  => 'buyer@example.com',
            'customer_phone'  => '081234567890',
            'meta'            => ['catalog_country_code' => 'MY', 'catalog_category_slug' => 'delta-force-garena-malaysia'],
        ]);

        $mockClient = Mockery::mock(DigiflazzClient::class);
        $mockClient->shouldReceive('transaction')
            ->once()
            ->withArgs(function (array $order): bool {
                return $order['buyer_sku_code'] === 'pre37636779'
                    && $order['customer_no'] === '8877665544'
                    && $order['max_price'] === 4980
                    && !empty($order['ref_id']);
            })
            ->andReturnUsing(function (array $order): array {
                return [
                    'ref_id'         => $order['ref_id'],
                    'customer_no'    => $order['customer_no'],
                    'buyer_sku_code' => $order['buyer_sku_code'],
                    'status'         => 'Pending',
                    'rc'             => '03',
                    'message'        => 'Transaksi Pending',
                    'price'          => 4922,
                ];
            });
        $this->app->instance(DigiflazzClient::class, $mockClient);

        $fulfilled = app(DigiflazzFulfillmentService::class)->fulfill($tx);
        $this->assertSame(VipTransaction::STATUS_PROCESSING, $fulfilled->status);
        $this->assertNotNull($fulfilled->provider_ref_id);

        // Kirim callback webhook Digiflazz Sukses dengan signature HMAC-SHA1 valid
        $webhookPayload = json_encode([
            'data' => [
                'ref_id'         => $fulfilled->provider_ref_id,
                'customer_no'    => '8877665544',
                'buyer_sku_code' => 'pre37636779',
                'status'         => 'Sukses',
                'rc'             => '00',
                'sn'             => 'DFMY-SN-999111',
                'message'        => 'Transaksi Sukses',
                'price'          => 4922,
            ],
        ]);
        $signature = 'sha1=' . hash_hmac('sha1', $webhookPayload, 'test-secret-aligo-intl');

        $cb1 = $this->call('POST', '/webhooks/digiflazz', [], [], [], [
            'CONTENT_TYPE'       => 'application/json',
            'HTTP_X_HUB_SIGNATURE' => $signature,
            'HTTP_X_DIGIFLAZZ_EVENT' => 'update',
        ], $webhookPayload);
        $cb1->assertOk()->assertJson(['message' => 'applied']);

        $fulfilled->refresh();
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $fulfilled->status);
        $this->assertSame('DFMY-SN-999111', $fulfilled->provider_sn);
        $this->assertSame('MY', data_get($fulfilled->meta, 'catalog_country_code'));

        // Callback duplikat harus idempoten ('duplicate')
        $cb2 = $this->call('POST', '/webhooks/digiflazz', [], [], [], [
            'CONTENT_TYPE'       => 'application/json',
            'HTTP_X_HUB_SIGNATURE' => $signature,
            'HTTP_X_DIGIFLAZZ_EVENT' => 'update',
        ], $webhookPayload);
        $cb2->assertOk()->assertJson(['message' => 'duplicate']);
    }
}
