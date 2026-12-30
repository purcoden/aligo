<?php

namespace Tests\Feature;

use App\Models\ManualTransferAccount;
use App\Models\PaymentSetting;
use App\Models\ServiceCategory;
use App\Models\ServiceCountryMapping;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Digiflazz\DigiflazzCatalogSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Independent Code Review Test Suite — menguji celah yang belum tercakup
 * oleh 153 test sebelumnya:
 * 1. Bypass validasi checkout saat category_slug dihilangkan pada SKU INTL (mapping OFF).
 * 2. Bypass validasi country_code palsu saat category_slug dihilangkan.
 * 3. Kebocoran SKU INTL pada StorefrontController::search() karena country_scope tidak di-select.
 * 4. Konsistensi idempotency_key lintas negara (replay identik = 200, negara berbeda = 422).
 * 5. Deteksi provider_type majemuk pada DigiflazzCatalogSync::isInternationalType().
 * 6. Rollback & re-apply migration 2026_12_30_170000_create_international_catalog_tables.
 */
class InternationalCatalogCodeReviewTest extends TestCase
{
    use RefreshDatabase;

    private function seedManualAccount(): ManualTransferAccount
    {
        PaymentSetting::current();

        return ManualTransferAccount::create([
            'bank_code'      => 'bca',
            'bank_name'      => 'BCA',
            'account_number' => '1234567890',
            'account_holder' => 'PT ALIGO REVIEW',
            'is_active'      => true,
            'sort_order'     => 1,
        ]);
    }

    public function test_checkout_without_category_slug_must_reject_intl_sku_when_all_country_mappings_are_disabled(): void
    {
        config([
            'digiflazz.enabled'             => true,
            'digiflazz.fulfillment_enabled' => true,
            'vip_reseller.enabled'          => false,
        ]);

        $account = $this->seedManualAccount();

        $pubgMy = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'MY', 'name' => 'PUBG Mobile (Malaysia)',
            'provider_brand' => 'PUBG MOBILE', 'label' => 'PUBG Mobile (Malaysia)', 'slug' => 'pubg-mobile-malaysia',
            'input_type' => 'game_id', 'is_active' => true,
        ]);

        $pubgGbl = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $pubgMy->id, 'code' => 'pubg-gbl-60-rev', 'category' => 'PUBG Mobile (Malaysia)',
            'provider_category' => 'Games', 'provider_type' => 'Global', 'country_scope' => VipService::SCOPE_INTL,
            'name' => 'PUBG Mobile 60 UC', 'price_basic' => 14500, 'margin_type' => 'flat',
            'margin_value' => 400, 'sell_price' => 14900, 'status' => 'available', 'is_active' => true,
            'unlimited_stock' => true,
        ]);

        // Mapping MY dinonaktifkan: halaman /produk/pubg-mobile-malaysia = 404
        ServiceCountryMapping::create([
            'service_category_id' => $pubgMy->id, 'vip_service_id' => $pubgGbl->id,
            'country_code' => 'MY', 'region_badge' => 'Malaysia', 'is_active' => false,
        ]);

        // Manipulasi: kirim POST /checkout TANPA category_slug
        $res = $this->postJson('/checkout', [
            'service_id'                 => $pubgGbl->id,
            'target'                     => '5123456789',
            'name'                       => 'Attacker',
            'email'                      => 'attacker1@example.com',
            'phone'                      => '081211112222',
            'payment_group'              => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel'            => 'manual',
            'manual_transfer_account_id' => $account->id,
            'terms_accepted'             => true,
        ]);

        // Seharusnya DITOLAK 422 karena tidak ada mapping negara aktif!
        $res->assertStatus(422);
    }

    public function test_checkout_without_category_slug_must_reject_invalid_country_code(): void
    {
        config([
            'digiflazz.enabled'             => true,
            'digiflazz.fulfillment_enabled' => true,
            'vip_reseller.enabled'          => false,
        ]);

        $account = $this->seedManualAccount();

        $dfMy = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'MY', 'name' => 'Delta Force Garena (Malaysia)',
            'provider_brand' => 'Delta Force', 'label' => 'Delta Force Garena (Malaysia)', 'slug' => 'delta-force-garena-malaysia',
            'input_type' => 'game_id', 'is_active' => true,
        ]);

        $dfMySku = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $dfMy->id, 'code' => 'pre37636779-rev', 'category' => 'Delta Force Garena (Malaysia)',
            'provider_category' => 'Games', 'provider_type' => 'Malaysia', 'country_scope' => VipService::SCOPE_INTL,
            'name' => 'Delta Force 19 Coins MY', 'price_basic' => 4922, 'margin_type' => 'flat',
            'margin_value' => 108, 'sell_price' => 5030, 'status' => 'available', 'is_active' => true,
            'unlimited_stock' => true,
        ]);
        ServiceCountryMapping::create([
            'service_category_id' => $dfMy->id, 'vip_service_id' => $dfMySku->id,
            'country_code' => 'MY', 'region_badge' => 'Malaysia', 'is_active' => true,
        ]);

        // Manipulasi: tanpa category_slug tapi kirim country_code = 'ZZ'
        $res = $this->postJson('/checkout', [
            'service_id'                 => $dfMySku->id,
            'country_code'               => 'ZZ',
            'target'                     => '9876543210',
            'name'                       => 'Attacker 2',
            'email'                      => 'attacker2@example.com',
            'phone'                      => '081211113333',
            'payment_group'              => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel'            => 'manual',
            'manual_transfer_account_id' => $account->id,
            'terms_accepted'             => true,
        ]);

        // Seharusnya DITOLAK 422 karena country_code tidak cocok!
        $res->assertStatus(422);
    }

    public function test_storefront_search_must_not_leak_intl_sku_linked_to_indonesia_category(): void
    {
        config(['digiflazz.enabled' => true]);
        Cache::flush();

        $mlId = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => null, 'name' => 'MOBILE LEGENDS',
            'provider_brand' => 'MOBILE LEGENDS', 'label' => 'Mobile Legends', 'slug' => 'mobile-legends',
            'input_type' => 'game_id_zone', 'is_active' => true,
        ]);

        // SKU Indonesia normal (Rp20.500)
        VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $mlId->id, 'code' => 'ml-id-normal', 'category' => 'MOBILE LEGENDS',
            'provider_category' => 'Games', 'country_scope' => VipService::SCOPE_ID,
            'name' => 'MLBB 86 Diamonds ID', 'price_basic' => 20000, 'margin_type' => 'flat',
            'margin_value' => 500, 'sell_price' => 20500, 'status' => 'available', 'is_active' => true,
        ]);

        // SKU INTL yang secara historis/anomali masih memiliki service_category_id = mlId->id (lebih murah Rp5.000)
        VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $mlId->id, 'code' => 'ml-intl-leak', 'category' => 'MOBILE LEGENDS',
            'provider_category' => 'Games', 'provider_type' => 'Malaysia', 'country_scope' => VipService::SCOPE_INTL,
            'name' => 'LEAKED_MALAYSIA_EXCLUSIVE_TOKEN_999', 'price_basic' => 4500, 'margin_type' => 'flat',
            'margin_value' => 500, 'sell_price' => 5000, 'status' => 'available', 'is_active' => true,
        ]);

        $res = $this->getJson('/katalog/cari?q=mobile');
        $res->assertOk();

        $mlItem = collect($res->json())->firstWhere('slug', 'mobile-legends');
        $this->assertNotNull($mlItem);
        // Seharusnya min_price tetap 20500 (bukan 5000) dan keyword INTL tidak bocor!
        $this->assertSame(20500, $mlItem['min_price'], 'min_price kategori Indonesia bocor dari SKU INTL karena country_scope tidak di-select di search()!');
        $this->assertNotContains('leaked malaysia exclusive token 999', $mlItem['keywords']);
    }

    public function test_idempotency_key_replays_same_country_and_rejects_cross_country_reuse(): void
    {
        config([
            'digiflazz.enabled'             => true,
            'digiflazz.fulfillment_enabled' => true,
            'vip_reseller.enabled'          => false,
        ]);

        $account = $this->seedManualAccount();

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
        $pubgGbl = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $pubgMy->id, 'code' => 'pubg-gbl-idem', 'category' => 'PUBG Mobile (Malaysia)',
            'provider_category' => 'Games', 'provider_type' => 'Global', 'country_scope' => VipService::SCOPE_INTL,
            'name' => 'PUBG Mobile 60 UC', 'price_basic' => 14500, 'margin_type' => 'flat',
            'margin_value' => 400, 'sell_price' => 14900, 'status' => 'available', 'is_active' => true,
            'unlimited_stock' => true,
        ]);
        ServiceCountryMapping::create(['service_category_id' => $pubgMy->id, 'vip_service_id' => $pubgGbl->id, 'country_code' => 'MY', 'region_badge' => 'Malaysia', 'is_active' => true]);
        ServiceCountryMapping::create(['service_category_id' => $pubgSg->id, 'vip_service_id' => $pubgGbl->id, 'country_code' => 'SG', 'region_badge' => 'Singapore', 'is_active' => true]);

        $key = 'IdempKeyIntlReview123456';
        $base = [
            'service_id'                 => $pubgGbl->id,
            'category_slug'              => 'pubg-mobile-malaysia',
            'country_code'               => 'MY',
            'target'                     => '5123456789',
            'name'                       => 'Idem User',
            'email'                      => 'idem@example.com',
            'phone'                      => '081255556666',
            'payment_group'              => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel'            => 'manual',
            'manual_transfer_account_id' => $account->id,
            'idempotency_key'            => $key,
            'terms_accepted'             => true,
        ];

        $first = $this->postJson('/checkout', $base)->assertCreated();
        $replay = $this->postJson('/checkout', $base)->assertOk();
        $this->assertSame($first->json('data.reference'), $replay->json('data.reference'));

        // Gunakan kunci yang sama untuk negara berbeda (SG) -> harus ditolak 422 KEY_MISMATCH
        $cross = $this->postJson('/checkout', array_merge($base, [
            'category_slug' => 'pubg-mobile-singapore',
            'country_code'  => 'SG',
        ]));
        $cross->assertStatus(422);
    }

    public function test_migration_rollback_and_reapply_is_clean(): void
    {
        $migrationPath = 'database/migrations/2026_12_30_170000_create_international_catalog_tables.php';

        $this->assertTrue(Schema::hasTable('service_country_mappings'));
        $this->assertTrue(Schema::hasColumn('service_categories', 'country_code'));
        $this->assertTrue(Schema::hasColumn('vip_services', 'country_scope'));

        Artisan::call('migrate:rollback', ['--path' => $migrationPath, '--force' => true]);

        $this->assertFalse(Schema::hasTable('service_country_mappings'));
        $this->assertFalse(Schema::hasColumn('service_categories', 'country_code'));
        $this->assertFalse(Schema::hasColumn('vip_services', 'country_scope'));

        Artisan::call('migrate', ['--path' => $migrationPath, '--force' => true]);

        $this->assertTrue(Schema::hasTable('service_country_mappings'));
        $this->assertTrue(Schema::hasColumn('service_categories', 'country_code'));
        $this->assertTrue(Schema::hasColumn('vip_services', 'country_scope'));
    }

    public function test_compound_international_provider_type_detection_gap(): void
    {
        $this->assertTrue(DigiflazzCatalogSync::isInternationalType(VipService::KIND_GAME, 'Malaysia'));
        $this->assertTrue(DigiflazzCatalogSync::isInternationalType(VipService::KIND_GAME, 'Global'));
        $this->assertFalse(DigiflazzCatalogSync::isInternationalType(VipService::KIND_GAME, 'Umum'));
        $this->assertFalse(DigiflazzCatalogSync::isInternationalType(VipService::KIND_GAME, 'Indonesia'));
        // Cek apakah tipe majemuk seperti "Membership Malaysia" atau "Global Membership" terdeteksi:
        $this->assertTrue(
            DigiflazzCatalogSync::isInternationalType(VipService::KIND_GAME, 'Membership Malaysia'),
            'isInternationalType() tidak mendeteksi provider_type majemuk seperti "Membership Malaysia".'
        );
        $this->assertTrue(DigiflazzCatalogSync::isInternationalType(VipService::KIND_GAME, 'Global Membership'));
        $this->assertFalse(DigiflazzCatalogSync::isInternationalType(VipService::KIND_GAME, 'Membership'));
        $this->assertFalse(DigiflazzCatalogSync::isInternationalType(VipService::KIND_GAME, 'Tiket Rekrut'));
    }

    public function test_storefront_search_isolates_both_directions_id_to_intl_and_intl_to_id(): void
    {
        config(['digiflazz.enabled' => true]);
        Cache::flush();

        $mlId = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => null, 'name' => 'MOBILE LEGENDS',
            'provider_brand' => 'MOBILE LEGENDS', 'label' => 'Mobile Legends', 'slug' => 'mobile-legends',
            'input_type' => 'game_id_zone', 'is_active' => true,
        ]);
        $mlMy = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'MY', 'name' => 'Mobile Legends (Malaysia)',
            'provider_brand' => 'MOBILE LEGENDS', 'label' => 'Mobile Legends (Malaysia)', 'slug' => 'mobile-legends-malaysia',
            'input_type' => 'game_id_zone', 'is_active' => true,
        ]);

        $idSku = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $mlId->id, 'code' => 'ml-id-only', 'category' => 'MOBILE LEGENDS',
            'provider_category' => 'Games', 'country_scope' => VipService::SCOPE_ID,
            'name' => 'INDONESIA_ONLY_PACK_888', 'price_basic' => 2000, 'margin_type' => 'flat',
            'margin_value' => 100, 'sell_price' => 2100, 'status' => 'available', 'is_active' => true,
        ]);
        $mySku = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $mlMy->id, 'code' => 'ml-my-only', 'category' => 'Mobile Legends (Malaysia)',
            'provider_category' => 'Games', 'provider_type' => 'Malaysia', 'country_scope' => VipService::SCOPE_INTL,
            'name' => 'MALAYSIA_ONLY_PACK_777', 'price_basic' => 25000, 'margin_type' => 'flat',
            'margin_value' => 800, 'sell_price' => 25800, 'status' => 'available', 'is_active' => true,
        ]);

        // Mapping valid MY + injeksi ilegal SKU ID ke mapping MY
        ServiceCountryMapping::create(['service_category_id' => $mlMy->id, 'vip_service_id' => $mySku->id, 'country_code' => 'MY', 'region_badge' => 'Malaysia', 'is_active' => true]);
        ServiceCountryMapping::create(['service_category_id' => $mlMy->id, 'vip_service_id' => $idSku->id, 'country_code' => 'MY', 'region_badge' => 'Malaysia', 'is_active' => true]);

        $res = $this->getJson('/katalog/cari?q=mobile');
        $res->assertOk();

        $myItem = collect($res->json())->firstWhere('slug', 'mobile-legends-malaysia');
        $this->assertNotNull($myItem);
        $this->assertSame(25800, $myItem['min_price']);
        $this->assertNotContains('indonesia only pack 888', $myItem['keywords']);
    }

    public function test_digiflazz_sync_plan_matches_apply_for_intl_new_categories_and_manual_deactivated(): void
    {
        config(['digiflazz.sync_min_ratio' => 0.1]);

        $mlId = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => null, 'name' => 'MOBILE LEGENDS',
            'provider_brand' => 'MOBILE LEGENDS', 'label' => 'Mobile Legends', 'slug' => 'mobile-legends',
            'input_type' => 'game_id_zone', 'is_active' => true,
        ]);

        // Existing SKU yang dinonaktifkan manual (tetapi punya auto_inactive lama)
        VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $mlId->id,
            'code' => 'ml-manual-off', 'category' => 'MOBILE LEGENDS',
            'provider_category' => 'Games', 'provider_type' => 'Umum', 'country_scope' => VipService::SCOPE_ID,
            'name' => 'ML Manual OFF', 'price_basic' => 10000, 'margin_type' => 'flat',
            'margin_value' => 300, 'sell_price' => 10300, 'status' => 'empty', 'is_active' => false,
            'meta' => ['auto_inactive' => 'provider_unavailable', 'manual_deactivated' => 'pending_approval'],
        ]);

        $rows = [
            [
                'product_name' => 'ML Manual OFF', 'category' => 'Games', 'brand' => 'MOBILE LEGENDS',
                'type' => 'Umum', 'seller_name' => 'S1', 'price' => 10000, 'buyer_sku_code' => 'ml-manual-off',
                'buyer_product_status' => true, 'seller_product_status' => true, 'unlimited_stock' => true,
                'stock' => 0, 'multi' => true, 'start_cut_off' => '23:55', 'end_cut_off' => '00:05', 'desc' => 'ok',
            ],
            [
                'product_name' => 'Brand Baru MY 100 Coins', 'category' => 'Games', 'brand' => 'BRAND BARU INTL',
                'type' => 'Membership Malaysia', 'seller_name' => 'S2', 'price' => 15000, 'buyer_sku_code' => 'new-brand-my-100',
                'buyer_product_status' => true, 'seller_product_status' => true, 'unlimited_stock' => true,
                'stock' => 0, 'multi' => true, 'start_cut_off' => '23:55', 'end_cut_off' => '00:05', 'desc' => 'ok',
            ],
        ];

        $sync = new DigiflazzCatalogSync(\Mockery::mock(\App\Services\Digiflazz\DigiflazzClient::class));
        $plan = $sync->plan($rows);
        $this->assertSame([], $plan['new_categories']);
        $this->assertSame(0, $plan['reactivate']);

        $stats = $sync->apply($plan);
        $this->assertSame(0, $stats['categories']);
        $this->assertSame(0, $stats['reactivated']);
    }

    public function test_intl_category_does_not_force_indonesia_vip_reseller_nickname_check(): void
    {
        config([
            'digiflazz.enabled'             => true,
            'digiflazz.fulfillment_enabled' => true,
            'vip_reseller.enabled'          => true,
            'vip_reseller.api_id'           => 'dummy-id',
            'vip_reseller.api_key'          => 'dummy-key',
            'vip_reseller.active_games'     => ['mobile-legends'],
        ]);

        $account = $this->seedManualAccount();

        $mlJp = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'JP', 'name' => 'Mobile Legends (Japan)',
            'provider_brand' => 'MOBILE LEGENDS', 'label' => 'Mobile Legends (Japan)', 'slug' => 'mobile-legends-japan',
            'input_type' => 'game_id_zone', 'is_active' => true,
        ]);
        $mlGbl = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $mlJp->id, 'code' => 'ml-gbl-jp-nick', 'category' => 'Mobile Legends (Japan)',
            'provider_category' => 'Games', 'provider_type' => 'Global', 'country_scope' => VipService::SCOPE_INTL,
            'name' => 'MLBB 86 Diamonds Global', 'price_basic' => 21000, 'margin_type' => 'flat',
            'margin_value' => 800, 'sell_price' => 21800, 'status' => 'available', 'is_active' => true,
            'unlimited_stock' => true,
        ]);
        ServiceCountryMapping::create(['service_category_id' => $mlJp->id, 'vip_service_id' => $mlGbl->id, 'country_code' => 'JP', 'region_badge' => 'Japan', 'is_active' => true]);

        // Halaman produk JP tidak boleh mewajibkan cek ID Indonesia
        $this->get('/produk/mobile-legends-japan')
            ->assertOk()
            ->assertSee('"requireCheck":false', false)
            ->assertSee('"nicknameUrl":null', false);

        // Endpoint cek-id JP menolak ramah 422 tanpa memanggil VIP Reseller Indonesia
        $this->postJson('/produk/mobile-legends-japan/cek-id', ['target' => '12345678', 'zone' => '1234'])
            ->assertStatus(422);

        // Checkout JP tetap lolos tanpa harus lulus cek nickname Indonesia
        $this->postJson('/checkout', [
            'service_id'                 => $mlGbl->id,
            'category_slug'              => 'mobile-legends-japan',
            'country_code'               => 'JP',
            'target'                     => '12345678',
            'zone'                       => '1234',
            'name'                       => 'JP Player',
            'email'                      => 'jp.player@example.com',
            'phone'                      => '081277778888',
            'payment_group'              => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel'            => 'manual',
            'manual_transfer_account_id' => $account->id,
            'terms_accepted'             => true,
        ])->assertCreated();
    }

    public function test_indonesia_checkout_without_category_slug_stays_compatible_but_rejects_foreign_country_code(): void
    {
        config([
            'digiflazz.enabled'             => true,
            'digiflazz.fulfillment_enabled' => true,
            'vip_reseller.enabled'          => false,
        ]);

        $account = $this->seedManualAccount();

        $ffId = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => null, 'name' => 'FREE FIRE',
            'provider_brand' => 'FREE FIRE', 'label' => 'Free Fire', 'slug' => 'free-fire',
            'input_type' => 'game_id', 'is_active' => true,
        ]);
        $ffSku = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $ffId->id, 'code' => 'ff-id-70', 'category' => 'FREE FIRE',
            'provider_category' => 'Games', 'provider_type' => 'Umum', 'country_scope' => VipService::SCOPE_ID,
            'name' => 'Free Fire 70 Diamonds', 'price_basic' => 9500, 'margin_type' => 'flat',
            'margin_value' => 250, 'sell_price' => 9750, 'status' => 'available', 'is_active' => true,
            'unlimited_stock' => true,
        ]);

        // Normal ID checkout tanpa category_slug tetap berhasil (backward-compatible)
        $this->postJson('/checkout', [
            'service_id'                 => $ffSku->id,
            'target'                     => '1234567890',
            'name'                       => 'ID User',
            'email'                      => 'id.user@example.com',
            'phone'                      => '081299990001',
            'payment_group'              => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel'            => 'manual',
            'manual_transfer_account_id' => $account->id,
            'terms_accepted'             => true,
        ])->assertCreated();

        // Kirim country_code asing pada SKU Indonesia tanpa category_slug -> DITOLAK 422
        $this->postJson('/checkout', [
            'service_id'                 => $ffSku->id,
            'country_code'               => 'MY',
            'target'                     => '1234567890',
            'name'                       => 'ID User 2',
            'email'                      => 'id.user2@example.com',
            'phone'                      => '081299990002',
            'payment_group'              => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel'            => 'manual',
            'manual_transfer_account_id' => $account->id,
            'terms_accepted'             => true,
        ])->assertStatus(422);
    }

    public function test_customer_no_formatter_respects_checkout_context_category_id(): void
    {
        $catPrimary = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'MY', 'name' => 'Test Game (Malaysia)',
            'provider_brand' => 'TEST', 'label' => 'Test Game (Malaysia)', 'slug' => 'test-game-malaysia',
            'input_type' => 'game_id', 'is_active' => true,
        ]);
        $catSecondary = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'JP', 'name' => 'Test Game (Japan)',
            'provider_brand' => 'TEST', 'label' => 'Test Game (Japan)', 'slug' => 'test-game-japan',
            'input_type' => 'game_id_server', 'is_active' => true,
        ]);
        $svc = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $catPrimary->id, 'code' => 'test-gbl-1', 'category' => 'Test Game (Malaysia)',
            'provider_category' => 'Games', 'provider_type' => 'Global', 'country_scope' => VipService::SCOPE_INTL,
            'name' => 'Test Global 100', 'price_basic' => 10000, 'margin_type' => 'flat',
            'margin_value' => 300, 'sell_price' => 10300, 'status' => 'available', 'is_active' => true,
        ]);

        $tx = new VipTransaction([
            'kind'           => VipService::KIND_GAME,
            'vip_service_id' => $svc->id,
            'target'         => '11223344',
            'zone'           => 'Asia',
            'meta'           => ['catalog_category_id' => $catSecondary->id, 'catalog_country_code' => 'JP'],
        ]);
        $tx->setRelation('service', $svc);

        // Mengikuti input_type secondary category (game_id_server -> "11223344|Asia"), bukan primary (game_id -> "11223344Asia")
        $this->assertSame('11223344|Asia', \App\Services\Digiflazz\CustomerNoFormatter::format($tx));
    }
}
