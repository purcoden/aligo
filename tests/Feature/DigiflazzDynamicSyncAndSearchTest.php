<?php

namespace Tests\Feature;

use App\Http\Controllers\Store\StorefrontController;
use App\Models\Role;
use App\Models\ServiceCategory;
use App\Models\ServicePriceHistory;
use App\Models\User;
use App\Models\VipService;
use App\Services\Vipayment\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DigiflazzDynamicSyncAndSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'digiflazz.mode' => 'development',
            'digiflazz.pricelist_credentials' => 'mode',
            'digiflazz.ca_bundle' => null,
            'digiflazz.retry_sleep_ms' => 0,
            'digiflazz.fulfillment_enabled' => false,
            'digiflazz.auto_activate_new_skus' => true,
            'digiflazz.credentials.development' => [
                'username' => 'devuser',
                'api_key' => 'secret-dev-key-test-only',
            ],
            'cache.stores.file.path' => sys_get_temp_dir().'/favor-test-cache-'.static::class,
            'vipayment.not_sellable' => [],
        ]);

        Cache::store('file')->flush();
        Cache::flush();
    }

    /** @param array<string, mixed> $overrides */
    private function digiflazzItem(string $sku, array $overrides = []): array
    {
        return $overrides + [
            'product_name' => "Produk {$sku}",
            'category' => 'Games',
            'brand' => 'MOBILE LEGENDS',
            'type' => 'Umum',
            'seller_name' => 'PT Digiflazz Seller',
            'price' => 15000,
            'buyer_sku_code' => $sku,
            'buyer_product_status' => true,
            'seller_product_status' => true,
            'unlimited_stock' => true,
            'stock' => 0,
            'multi' => true,
            'start_cut_off' => '00:00',
            'end_cut_off' => '00:00',
            'desc' => 'Deskripsi produk',
        ];
    }

    /** @param array<int, array<string, mixed>> $items */
    private function fakeDigiflazzCatalog(array $items): void
    {
        Cache::store('file')->flush();
        Http::swap(new Factory);
        Http::fake([
            'api.digiflazz.com/v1/price-list' => Http::response(['data' => $items], 200),
        ]);
    }

    private function createAdmin(): User
    {
        $role = Role::create(['name' => 'Admin Sync Test']);
        $moduleId = DB::table('modules')->where('slug', 'services')->value('id')
            ?: DB::table('modules')->insertGetId([
                'name' => 'Layanan',
                'slug' => 'services',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        DB::table('role_permissions')->insert([
            'role_id' => $role->id,
            'module_id' => $moduleId,
            'can_view' => 1,
            'can_create' => 1,
            'can_edit' => 1,
            'can_delete' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return User::factory()->create(['role_id' => $role->id]);
    }

    public function test_new_digiflazz_product_is_synced_invalidates_stale_cache_and_appears_in_admin_and_public_search(): void
    {
        $admin = $this->createAdmin();

        // 1. Sinkronisasi awal: 1 produk Mobile Legends
        $this->fakeDigiflazzCatalog([
            $this->digiflazzItem('ML-86', [
                'product_name' => 'Mobile Legends 86 Diamonds',
                'brand' => 'MOBILE LEGENDS',
                'price' => 20000,
            ]),
        ]);

        $this->actingAs($admin)
            ->postJson(route('services.sync', 'game'))
            ->assertOk()
            ->assertJsonPath('summary.created', 1);

        // Hangatkan cache pencarian publik sebelum produk baru ditambahkan di Digiflazz
        $warm = $this->getJson(route('storefront.search'))->assertOk();
        $warm->assertHeader('Cache-Control');
        $this->assertTrue(Cache::has(StorefrontController::SEARCH_INDEX_CACHE_KEY));
        $this->assertCount(1, $warm->json());

        // 2. Client menambahkan 2 produk baru di Digiflazz:
        //    - Produk baru di brand LAMA ("Weekly Diamond Pass Spesial")
        //    - Produk baru di brand BARU ("WUTHERING WAVES" -> "Lunite Subscription 30 Hari")
        $this->fakeDigiflazzCatalog([
            $this->digiflazzItem('ML-86', [
                'product_name' => 'Mobile Legends 86 Diamonds',
                'brand' => 'MOBILE LEGENDS',
                'price' => 21000, // harga produk lama diperbarui tanpa duplikasi
            ]),
            $this->digiflazzItem('ML-WDP', [
                'product_name' => 'Weekly Diamond Pass Spesial',
                'brand' => 'MOBILE LEGENDS',
                'price' => 27000,
            ]),
            $this->digiflazzItem('WW-LUNITE', [
                'product_name' => 'Lunite Subscription 30 Hari',
                'brand' => 'WUTHERING WAVES',
                'price' => 75000,
            ]),
        ]);

        $this->actingAs($admin)
            ->postJson(route('services.sync', 'game'))
            ->assertOk()
            ->assertJsonPath('summary.created', 2)
            ->assertJsonPath('summary.updated', 1);

        // Tidak ada duplikasi pada SKU lama
        $this->assertSame(3, VipService::where('provider', VipService::PROVIDER_DIGIFLAZZ)->count());
        $this->assertSame(21000, VipService::where('code', 'ML-86')->value('price_basic'));

        // Cache pencarian publik sudah diinvalidasi otomatis setelah sync
        $this->assertFalse(Cache::has(StorefrontController::SEARCH_INDEX_CACHE_KEY));

        // 3. Search Admin langsung menemukan produk baru (berdasarkan nama produk, SKU, maupun brand)
        $adminSearchProduct = $this->actingAs($admin)
            ->getJson(route('services.index', ['kind' => 'game', 'q' => 'Lunite Subscription']))
            ->assertOk();
        $this->assertSame(1, $adminSearchProduct->json('recordsFiltered'));
        $this->assertSame('WW-LUNITE', $adminSearchProduct->json('data.0.code'));

        $adminSearchBrand = $this->actingAs($admin)
            ->getJson(route('services.index', ['kind' => 'game', 'q' => 'Weekly Diamond Pass']))
            ->assertOk();
        $this->assertSame(1, $adminSearchBrand->json('recordsFiltered'));
        $this->assertSame('ML-WDP', $adminSearchBrand->json('data.0.code'));

        // 4. Search Publik langsung menemukan brand baru MAUPUN produk baru berdasarkan nama produk
        $publicAll = $this->getJson(route('storefront.search'))->assertOk()->json();
        $this->assertCount(2, $publicAll);

        $publicByNewBrand = $this->getJson(route('storefront.search', ['q' => 'Wuthering Waves']))->assertOk()->json();
        $this->assertCount(1, $publicByNewBrand);
        $this->assertSame('WUTHERING WAVES', $publicByNewBrand[0]['name']);

        $publicByNewProductInNewBrand = $this->getJson(route('storefront.search', ['q' => 'Lunite Subscription']))->assertOk()->json();
        $this->assertCount(1, $publicByNewProductInNewBrand);
        $this->assertSame('WUTHERING WAVES', $publicByNewProductInNewBrand[0]['name']);

        $publicByNewProductInExistingBrand = $this->getJson(route('storefront.search', ['q' => 'Weekly Diamond Pass']))->assertOk()->json();
        $this->assertCount(1, $publicByNewProductInExistingBrand);
        $this->assertSame('MOBILE LEGENDS', $publicByNewProductInExistingBrand[0]['name']);
    }

    public function test_inactive_or_unavailable_digiflazz_products_are_not_purchasable_and_not_indexed_as_available_public_products(): void
    {
        $admin = $this->createAdmin();

        $this->fakeDigiflazzCatalog([
            $this->digiflazzItem('GAME-OK', [
                'product_name' => 'Paket Aktif 100 Koin',
                'brand' => 'GAME BARU',
                'buyer_product_status' => true,
                'seller_product_status' => true,
            ]),
            $this->digiflazzItem('GAME-OFF', [
                'product_name' => 'Paket Nonaktif Rahasia 999',
                'brand' => 'GAME BARU',
                'buyer_product_status' => true,
                'seller_product_status' => false,
            ]),
            $this->digiflazzItem('BRAND-EMPTY', [
                'product_name' => 'Brand Kosong Total',
                'brand' => 'BRAND KOSONG',
                'buyer_product_status' => false,
                'seller_product_status' => false,
            ]),
        ]);

        $this->actingAs($admin)->postJson(route('services.sync', 'game'))->assertOk();

        // Produk nonaktif tetap tersimpan di DB (tidak dihapus), tetapi is_active=false dan status=empty
        $inactive = VipService::where('code', 'GAME-OFF')->firstOrFail();
        $this->assertFalse($inactive->is_active);
        $this->assertSame('empty', $inactive->status);

        // Tidak muncul sebagai displayable/sellable
        config(['digiflazz.fulfillment_enabled' => true]);
        $this->assertSame(['GAME-OK'], VipService::sellable()->pluck('code')->all());

        // Pencarian publik tidak menemukan nama produk nonaktif maupun brand yang seluruh SKU-nya nonaktif
        $this->assertCount(0, $this->getJson(route('storefront.search', ['q' => 'Paket Nonaktif Rahasia']))->assertOk()->json());
        $this->assertCount(0, $this->getJson(route('storefront.search', ['q' => 'BRAND KOSONG']))->assertOk()->json());
        $this->assertCount(1, $this->getJson(route('storefront.search', ['q' => 'Paket Aktif 100 Koin']))->assertOk()->json());
    }

    public function test_failed_sync_does_not_corrupt_existing_catalog_and_repeated_sync_is_idempotent(): void
    {
        $admin = $this->createAdmin();

        $catalog = [
            $this->digiflazzItem('SKU-1', ['product_name' => 'Item Satu', 'brand' => 'ARENA X']),
            $this->digiflazzItem('SKU-2', ['product_name' => 'Item Dua', 'brand' => 'ARENA X']),
        ];

        $this->fakeDigiflazzCatalog($catalog);
        $this->actingAs($admin)->postJson(route('services.sync', 'game'))
            ->assertOk()
            ->assertJsonPath('summary.created', 2);

        // Sinkronisasi berulang dengan data sama: idempotent (0 created, 0 updated, 2 unchanged)
        $this->fakeDigiflazzCatalog($catalog);
        $this->actingAs($admin)->postJson(route('services.sync', 'game'))
            ->assertOk()
            ->assertJsonPath('summary.created', 0)
            ->assertJsonPath('summary.updated', 0)
            ->assertJsonPath('summary.unchanged', 2);

        // Kegagalan API Digiflazz tidak merusak katalog lama
        Cache::store('file')->flush();
        Http::swap(new Factory);
        Http::fake([
            'api.digiflazz.com/v1/price-list' => Http::response(['data' => ['rc' => '99', 'message' => 'Gangguan server']], 503),
        ]);

        $this->actingAs($admin)->postJson(route('services.sync', 'game'))->assertStatus(422);

        $this->assertSame(2, VipService::where('provider', VipService::PROVIDER_DIGIFLAZZ)->where('status', 'available')->count());
        $this->assertCount(1, $this->getJson(route('storefront.search', ['q' => 'Item Satu']))->assertOk()->json());
    }

    public function test_admin_search_supports_curated_category_label_pagination_and_filters(): void
    {
        $admin = $this->createAdmin();

        $items = [];
        for ($i = 1; $i <= 12; $i++) {
            $items[] = $this->digiflazzItem("ML-{$i}", [
                'product_name' => "Diamond Pack {$i}",
                'brand' => 'MOBILE LEGENDS',
                'price' => 10000 + ($i * 1000),
            ]);
        }
        $items[] = $this->digiflazzItem('PULSA-10', [
            'product_name' => 'Pulsa Telkomsel 10.000',
            'category' => 'Pulsa',
            'brand' => 'TELKOMSEL',
            'price' => 10500,
        ]);

        $this->fakeDigiflazzCatalog($items);
        $this->actingAs($admin)->postJson(route('services.sync', 'game'))->assertOk();

        // Ubah label kategori menjadi nama kurasi yang berbeda dari kolom raw category
        $cat = ServiceCategory::where('kind', 'game')->where('name', 'MOBILE LEGENDS')->firstOrFail();
        $cat->update(['label' => 'MLBB Nusantara']);

        // Search admin berdasarkan label kategori kurasi tetap menemukan produk
        $byLabel = $this->actingAs($admin)
            ->getJson(route('services.index', ['kind' => 'game', 'q' => 'MLBB Nusantara', 'length' => 5, 'start' => 0]))
            ->assertOk();
        $this->assertSame(12, $byLabel->json('recordsFiltered'));
        $this->assertCount(5, $byLabel->json('data'));

        // Halaman kedua pagination mengembalikan 5 item berikutnya tanpa kehilangan data
        $page2 = $this->actingAs($admin)
            ->getJson(route('services.index', ['kind' => 'game', 'q' => 'MLBB Nusantara', 'length' => 5, 'start' => 5]))
            ->assertOk();
        $this->assertSame(12, $page2->json('recordsFiltered'));
        $this->assertCount(5, $page2->json('data'));

        // Filter prepaid menemukan produk non-game berdasarkan provider_category
        $prepaid = $this->actingAs($admin)
            ->getJson(route('services.index', ['kind' => 'prepaid', 'q' => 'Pulsa', 'provider' => 'digiflazz', 'status' => 'available']))
            ->assertOk();
        $this->assertSame(1, $prepaid->json('recordsFiltered'));
        $this->assertSame('PULSA-10', $prepaid->json('data.0.code'));
    }

    public function test_digiflazz_price_margin_calculation_is_applied_once_and_never_doubled(): void
    {
        $admin = $this->createAdmin();

        // Harga modal Digiflazz Rp216.000 dengan default margin 10% (percent) & rounding 100
        config([
            'digiflazz.default_margin' => ['type' => 'percent', 'value' => 10],
            'digiflazz.price_rounding' => 100,
        ]);

        $this->fakeDigiflazzCatalog([
            $this->digiflazzItem('ML-216K', [
                'product_name' => 'Mobile Legends 1000 Diamonds',
                'brand' => 'MOBILE LEGENDS',
                'price' => 216000,
            ]),
        ]);

        $this->actingAs($admin)->postJson(route('services.sync', 'game'))->assertOk();

        $expectedSell = \App\Support\ProgressivePricing::calculateSellPrice(216000, 'mobile-legends');
        $svc = VipService::where('code', 'ML-216K')->firstOrFail();
        $this->assertSame(216000, (int) $svc->price_basic);
        $this->assertSame($expectedSell, (int) $svc->sell_price);

        // Sync ulang dengan harga sama tidak pernah menerapkan margin kedua kalinya
        $this->fakeDigiflazzCatalog([
            $this->digiflazzItem('ML-216K', [
                'product_name' => 'Mobile Legends 1000 Diamonds',
                'brand' => 'MOBILE LEGENDS',
                'price' => 216000,
            ]),
        ]);
        $this->actingAs($admin)->postJson(route('services.sync', 'game'))->assertOk();
        $svc->refresh();
        $this->assertSame(216000, (int) $svc->price_basic);
        $this->assertSame($expectedSell, (int) $svc->sell_price);
    }

    public function test_admin_margin_changes_and_provider_price_updates_keep_admin_search_and_checkout_consistent(): void
    {
        $admin = $this->createAdmin();
        config([
            'digiflazz.default_margin' => ['type' => 'percent', 'value' => 10],
            'digiflazz.price_rounding' => 100,
            'digiflazz.fulfillment_enabled' => true,
        ]);

        $this->fakeDigiflazzCatalog([
            $this->digiflazzItem('ML-216K', [
                'product_name' => 'Mobile Legends 1000 Diamonds',
                'brand' => 'MOBILE LEGENDS',
                'price' => 216000,
            ]),
        ]);
        $this->actingAs($admin)->postJson(route('services.sync', 'game'))->assertOk();

        $svc = VipService::where('code', 'ML-216K')->firstOrFail();

        // 1. Jika admin set margin flat Rp10.000 -> harga jual menjadi tepat Rp226.000 (sumber selisih Rp10.000)
        $this->actingAs($admin)->putJson(route('services.update', $svc), [
            'margin_type' => 'flat',
            'margin_value' => 10000,
            'is_active' => true,
        ])->assertOk()->assertJsonPath('sell_price', 226000);

        $this->assertSame(226000, (int) $svc->fresh()->sell_price);
        $this->assertTrue(ServicePriceHistory::where('vip_service_id', $svc->id)->where('new_sell', 226000)->exists());

        // 2. Jika admin ingin harga website SAMA dengan harga Digiflazz (margin 0) -> sell_price = 216.000
        $this->actingAs($admin)->putJson(route('services.update', $svc), [
            'margin_type' => 'percent',
            'margin_value' => 0,
            'is_active' => true,
        ])->assertOk()->assertJsonPath('sell_price', 216000);

        // Konsisten di Admin search, Public search (min_price), dan halaman produk
        $adminRow = $this->actingAs($admin)
            ->getJson(route('services.index', ['kind' => 'game', 'q' => 'ML-216K']))
            ->assertOk()
            ->json('data.0');
        $this->assertSame(216000, $adminRow['base_price']);
        $this->assertSame(216000, $adminRow['sell_price']);

        $publicSearch = $this->getJson(route('storefront.search', ['q' => 'Mobile Legends 1000 Diamonds']))
            ->assertOk()
            ->json();
        $this->assertCount(1, $publicSearch);
        $this->assertSame(216000, $publicSearch[0]['min_price']);

        // 3. Checkout memakai harga server (216.000), bukan harga dari frontend;
        //    dan transaksi yang sudah dibuat tidak berubah walau harga Digiflazz berubah sesudahnya.
        $orderService = app(OrderService::class);
        $trx = $orderService->draft($svc->fresh(), [
            'target' => '12345678',
            'zone' => '1234',
            'quantity' => 1,
            'customer_name' => 'Pembeli Uji',
            'customer_email' => 'buyer@gmail.com',
            'customer_phone' => '081374928154',
            'payment_group' => 'manual_transfer',
        ]);

        $this->assertSame(216000, (int) $trx->cost_price);
        $this->assertSame(216000, (int) $trx->sell_price);

        // 4. Harga di Digiflazz naik menjadi Rp220.000 dan di-sync ulang:
        //    - price_basic & sell_price layanan ikut naik ke Rp220.000 (margin 0% admin dipertahankan)
        //    - transaksi yang sedang berjalan TETAP Rp216.000 (tidak rusak)
        $this->fakeDigiflazzCatalog([
            $this->digiflazzItem('ML-216K', [
                'product_name' => 'Mobile Legends 1000 Diamonds',
                'brand' => 'MOBILE LEGENDS',
                'price' => 220000,
            ]),
        ]);
        $this->actingAs($admin)->postJson(route('services.sync', 'game'))->assertOk();

        $svc->refresh();
        $trx->refresh();
        $expectedUpdatedSell = \App\Support\ProgressivePricing::calculateSellPrice(220000, 'mobile-legends');
        $this->assertSame(220000, (int) $svc->price_basic);
        $this->assertSame($expectedUpdatedSell, (int) $svc->sell_price);
        $this->assertSame(216000, (int) $trx->sell_price);

        // Search publik otomatis menyajikan harga terbaru setelah cache diinvalidasi
        $publicAfter = $this->getJson(route('storefront.search', ['q' => 'Mobile Legends 1000 Diamonds']))
            ->assertOk()
            ->json();
        $this->assertSame($expectedUpdatedSell, $publicAfter[0]['min_price']);
    }

    public function test_digiflazz_uses_seller_price_never_max_price_and_matches_valorant_rounding_and_seller_switch(): void
    {
        $admin = $this->createAdmin();
        config([
            'digiflazz.default_margin' => ['type' => 'percent', 'value' => 10],
            'digiflazz.price_rounding' => 100,
            'digiflazz.fulfillment_enabled' => true,
        ]);

        // Simulasi fixture Valorant sesuai screenshot Digiflazz (Harga Max TIDAK dipakai sebagai harga dasar)
        $this->fakeDigiflazzCatalog([
            $this->digiflazzItem('VAL1000', [
                'product_name' => 'Valorant 1000 Points',
                'brand' => 'Valorant',
                'seller_name' => 'Seller Alpha',
                'price' => 100621,
                'max_price' => 107500, // field ekstra non-modal: harus diabaikan
            ]),
            $this->digiflazzItem('VAL1475', [
                'product_name' => 'Valorant 1475 Points',
                'brand' => 'Valorant',
                'seller_name' => 'Seller Alpha',
                'price' => 154569,
                'max_price' => 160000,
            ]),
            $this->digiflazzItem('VAL2000', [
                'product_name' => 'Valorant 2000 Points',
                'brand' => 'Valorant',
                'seller_name' => 'Seller Lama',
                'price' => 205400, // harga seller sebelumnya -> +10% = 225.940 -> rounding 100 = Rp226.000
                'max_price' => 216000,
            ]),
        ]);

        $this->actingAs($admin)->postJson(route('services.sync', 'game'))->assertOk();

        // Verifikasi mapping Harga Seller + ProgressivePricing
        $val1000 = VipService::where('code', 'VAL1000')->firstOrFail();
        $this->assertSame(100621, (int) $val1000->price_basic);
        $this->assertSame(\App\Support\ProgressivePricing::calculateSellPrice(100621, 'valorant'), (int) $val1000->sell_price);

        $val1475 = VipService::where('code', 'VAL1475')->firstOrFail();
        $this->assertSame(154569, (int) $val1475->price_basic);
        $this->assertSame(\App\Support\ProgressivePricing::calculateSellPrice(154569, 'valorant'), (int) $val1475->sell_price);

        $val2000 = VipService::where('code', 'VAL2000')->firstOrFail();
        $oldVal2000Sell = \App\Support\ProgressivePricing::calculateSellPrice(205400, 'valorant');
        $this->assertSame(205400, (int) $val2000->price_basic);
        $this->assertSame($oldVal2000Sell, (int) $val2000->sell_price);

        // Pergantian seller di Digiflazz pada VAL2000 -> Harga Seller baru Rp207.175 (bukan Harga Max Rp216.000)
        $this->fakeDigiflazzCatalog([
            $this->digiflazzItem('VAL1000', ['product_name' => 'Valorant 1000 Points', 'brand' => 'Valorant', 'seller_name' => 'Seller Alpha', 'price' => 100621]),
            $this->digiflazzItem('VAL1475', ['product_name' => 'Valorant 1475 Points', 'brand' => 'Valorant', 'seller_name' => 'Seller Alpha', 'price' => 154569]),
            $this->digiflazzItem('VAL2000', [
                'product_name' => 'Valorant 2000 Points',
                'brand' => 'Valorant',
                'seller_name' => 'Seller Baru',
                'price' => 207175,
                'max_price' => 216000,
            ]),
        ]);

        $this->actingAs($admin)->postJson(route('services.sync', 'game'))->assertOk();

        $val2000->refresh();
        $newVal2000Sell = \App\Support\ProgressivePricing::calculateSellPrice(207175, 'valorant');
        $this->assertSame('Seller Baru', $val2000->seller_name);
        $this->assertSame(207175, (int) $val2000->price_basic);
        $this->assertSame($newVal2000Sell, (int) $val2000->sell_price);

        // Checkout storefront dengan expected_price lama DITOLAK; dengan harga server terbaru DITERIMA
        $orderService = app(OrderService::class);
        try {
            $orderService->draft($val2000, [
                'target' => 'RiotUser#ID1',
                'quantity' => 1,
                'expected_price' => $oldVal2000Sell,
            ], [
                'customer_name' => 'Player',
                'customer_email' => 'player@gmail.com',
                'customer_phone' => '081374928154',
                'payment_group' => 'manual_transfer',
            ], guardPrice: true);
            $this->fail('Checkout seharusnya menolak expected_price lama setelah harga seller berubah.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Harga produk telah berubah', $e->getMessage());
        }

        $trx = $orderService->draft($val2000, [
            'target' => 'RiotUser#ID1',
            'quantity' => 1,
            'expected_price' => $newVal2000Sell,
        ], [
            'customer_name' => 'Player',
            'customer_email' => 'player@gmail.com',
            'customer_phone' => '081374928154',
            'payment_group' => 'manual_transfer',
        ], guardPrice: true);
        $this->assertSame(207175, (int) $trx->cost_price);
        $this->assertSame($newVal2000Sell, (int) $trx->sell_price);
    }

    public function test_active_product_with_unavailable_seller_or_zero_stock_cannot_be_purchased(): void
    {
        $admin = $this->createAdmin();
        config([
            'digiflazz.default_margin' => ['type' => 'percent', 'value' => 10],
            'digiflazz.price_rounding' => 100,
            'digiflazz.fulfillment_enabled' => true,
        ]);

        // Sync 1: VAL12000 aktif & tersedia (price 1.107.810 -> sell 1.218.600)
        $this->fakeDigiflazzCatalog([
            $this->digiflazzItem('VAL11000', ['product_name' => 'Valorant 11000 Points', 'brand' => 'Valorant', 'price' => 987298]),
            $this->digiflazzItem('VAL12000', ['product_name' => 'Valorant 12000 Points', 'brand' => 'Valorant', 'price' => 1107810]),
        ]);
        $this->actingAs($admin)->postJson(route('services.sync', 'game'))->assertOk();

        $val12000 = VipService::where('code', 'VAL12000')->firstOrFail();
        $this->assertTrue($val12000->is_active);
        $this->assertSame('available', $val12000->status);
        $this->assertSame(\App\Support\ProgressivePricing::calculateSellPrice(1107810, 'valorant'), (int) $val12000->sell_price);

        // Sync 2: Seller VAL12000 menjadi tidak tersedia (seller_product_status=false)
        // Status kurasi admin (is_active) TETAP true, namun status stok = empty -> tidak boleh bisa dibeli!
        $this->fakeDigiflazzCatalog([
            $this->digiflazzItem('VAL11000', ['product_name' => 'Valorant 11000 Points', 'brand' => 'Valorant', 'price' => 987298]),
            $this->digiflazzItem('VAL12000', [
                'product_name' => 'Valorant 12000 Points',
                'brand' => 'Valorant',
                'price' => 1107810,
                'seller_product_status' => false,
            ]),
        ]);
        $this->actingAs($admin)->postJson(route('services.sync', 'game'))->assertOk();

        $val12000->refresh();
        $this->assertTrue($val12000->is_active);
        $this->assertSame('empty', $val12000->status);
        $this->assertTrue($val12000->is_out_of_stock);
        $this->assertNotContains('VAL12000', VipService::sellable()->pluck('code')->all());

        // Checkout ditolak walau is_active=true karena stok/seller kosong
        $this->expectException(\RuntimeException::class);
        app(OrderService::class)->draft($val12000, ['target' => 'RiotUser#ID1', 'quantity' => 1]);
    }

    public function test_finite_zero_stock_marks_digiflazz_service_empty_even_when_flags_are_true(): void
    {
        $admin = $this->createAdmin();

        $this->fakeDigiflazzCatalog([
            $this->digiflazzItem('VAL-ZERO-STOCK', [
                'product_name' => 'Valorant Stok Habis',
                'brand' => 'Valorant',
                'price' => 50311,
                'buyer_product_status' => true,
                'seller_product_status' => true,
                'unlimited_stock' => false,
                'stock' => 0,
            ]),
        ]);
        $this->actingAs($admin)->postJson(route('services.sync', 'game'))->assertOk();

        $svc = VipService::where('code', 'VAL-ZERO-STOCK')->firstOrFail();
        $this->assertSame('empty', $svc->status);
        $this->assertFalse($svc->is_active);
        $this->assertTrue($svc->is_out_of_stock);
    }
}
