<?php

namespace Tests\Feature;

use App\Models\ManualTransferAccount;
use App\Models\PaymentSetting;
use App\Models\ServiceCategory;
use App\Models\ServicePriceHistory;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Digiflazz\DigiflazzCatalogSync;
use App\Services\Digiflazz\DigiflazzException;
use App\Services\Vipayment\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DigiflazzCatalogSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['digiflazz.auto_activate_new_skus' => true]);
    }

    private function row(string $sku, array $over = []): array
    {
        return $over + [
            'product_name' => "Produk {$sku}", 'category' => 'Games', 'brand' => 'GAME A', 'type' => 'Umum',
            'seller_name' => 'PT. X', 'price' => 10000, 'buyer_sku_code' => $sku,
            'buyer_product_status' => true, 'seller_product_status' => true, 'unlimited_stock' => true,
            'stock' => 0, 'multi' => true, 'start_cut_off' => '23:45', 'end_cut_off' => '00:15', 'desc' => 'Deskripsi',
        ];
    }

    private function sync(): DigiflazzCatalogSync
    {
        return app(DigiflazzCatalogSync::class);
    }

    public function test_plan_is_read_only(): void
    {
        $plan = $this->sync()->plan([$this->row('A1'), $this->row('P1', ['category' => 'Pulsa', 'brand' => 'XL'])]);

        $this->assertSame(2, $plan['create']);
        $this->assertSame(['game' => 1, 'prepaid' => 1], $plan['by_kind']);
        $this->assertSame(0, VipService::count());
        $this->assertSame(0, ServiceCategory::count());
    }

    public function test_apply_creates_active_services_with_separate_cost_and_sell_price(): void
    {
        config(['digiflazz.default_margin' => ['type' => 'percent', 'value' => 10.0], 'digiflazz.price_rounding' => 0]);

        $this->sync()->apply($this->sync()->plan([$this->row('A1', ['price' => 10000])]));

        $s = VipService::where('provider', 'digiflazz')->where('code', 'A1')->firstOrFail();
        $this->assertTrue($s->is_active);
        $this->assertSame('game', $s->kind);
        $this->assertSame(10000, $s->price_basic);
        $this->assertSame(\App\Support\ProgressivePricing::calculateSellPrice(10000, 'game-a'), $s->sell_price);     // ProgressivePricing otoritatif
        $this->assertSame('available', $s->status);
        $this->assertNotNull($s->service_category_id);
        $this->assertSame('GAME A', $s->serviceCategory->name);
        $this->assertSame(1, ServicePriceHistory::where('vip_service_id', $s->id)->count());
    }

    public function test_resync_preserves_admin_curation_and_inactive_state(): void
    {
        $this->sync()->apply($this->sync()->plan([$this->row('A1', ['price' => 10000])]));
        $s = VipService::where('code', 'A1')->first();
        $s->update(['is_active' => false, 'name' => 'Nama Custom Admin', 'margin_type' => 'flat', 'margin_value' => 500, 'input_type' => 'uid_zone']);

        $this->sync()->apply($this->sync()->plan([$this->row('A1', ['price' => 12000, 'product_name' => 'Nama Baru Provider'])]));

        $s->refresh();
        $this->assertFalse($s->is_active);                    // tidak diaktifkan kembali
        $this->assertSame('Nama Custom Admin', $s->name);     // nama custom dipertahankan
        $this->assertSame('uid_zone', $s->input_type);
        $this->assertSame(12000, $s->price_basic);            // harga modal ikut provider
        $this->assertSame(\App\Support\ProgressivePricing::calculateSellPrice(12000, 'game-a'), $s->sell_price);             // harga jual mengikuti ProgressivePricing
        $this->assertSame(1, VipService::where('code', 'A1')->count());
    }

    public function test_uncustomized_name_follows_provider_on_resync(): void
    {
        $this->sync()->apply($this->sync()->plan([$this->row('A1')]));
        $this->sync()->apply($this->sync()->plan([$this->row('A1', ['product_name' => 'Nama Baru Provider'])]));

        $this->assertSame('Nama Baru Provider', VipService::where('code', 'A1')->value('name'));
    }

    public function test_existing_vipayment_rows_and_same_code_coexist_untouched(): void
    {
        $vip = VipService::create([
            'kind' => 'game', 'provider' => 'vipayment', 'code' => 'A1', 'category' => 'Lama', 'name' => 'Lama',
            'price_basic' => 5000, 'status' => 'available', 'is_active' => true, 'margin_type' => 'percent', 'margin_value' => 0,
        ]);

        $plan = $this->sync()->plan([$this->row('A1')]);
        $this->assertSame(['A1'], $plan['sku_collisions_with_other_providers']);
        $this->sync()->apply($plan);

        $this->assertSame(2, VipService::where('code', 'A1')->count());
        $vip->refresh();
        $this->assertSame('Lama', $vip->name);
        $this->assertSame(5000, $vip->price_basic);
    }

    public function test_invalid_or_duplicate_rows_block_apply(): void
    {
        $plan = $this->sync()->plan([$this->row('A1', ['price' => 0]), $this->row('B1'), $this->row('B1')]);

        $this->assertCount(1, $plan['invalid']);
        $this->assertSame(['B1'], $plan['duplicates']);

        $this->expectException(DigiflazzException::class);
        try {
            $this->sync()->apply($plan);
        } finally {
            $this->assertSame(0, VipService::count());
        }
    }

    public function test_missing_sku_is_marked_empty_never_deleted(): void
    {
        $this->sync()->apply($this->sync()->plan([$this->row('A1'), $this->row('A2')]));
        $this->sync()->apply($this->sync()->plan([$this->row('A1')]));

        $a2 = VipService::where('code', 'A2')->first();
        $this->assertNotNull($a2);
        $this->assertSame('empty', $a2->status);
        $this->assertTrue($a2->is_active);   // is_active tidak disentuh
    }

    public function test_digiflazz_services_are_not_orderable_until_fulfillment_enabled(): void
    {
        $this->sync()->apply($this->sync()->plan([$this->row('A1')]));
        $s = VipService::where('code', 'A1')->first();

        config(['digiflazz.fulfillment_enabled' => false]);
        $this->assertTrue($s->is_sold_out);
        $this->assertSame(0, VipService::sellable()->where('provider', 'digiflazz')->count());

        config(['digiflazz.fulfillment_enabled' => true]);
        $this->assertFalse($s->fresh()->is_sold_out);
        $this->assertSame(1, VipService::sellable()->where('provider', 'digiflazz')->count());
    }

    public function test_unavailable_provider_status_becomes_empty_and_is_not_activated(): void
    {
        $this->sync()->apply($this->sync()->plan([$this->row('A1', ['seller_product_status' => false])]));

        $s = VipService::where('code', 'A1')->first();
        $this->assertSame('empty', $s->status);
        $this->assertFalse($s->is_active);   // stok/status provider kosong tidak diaktifkan
    }

    public function test_new_category_with_available_product_is_opened_while_fulfillment_disabled_and_existing_ones_are_reused(): void
    {
        config(['digiflazz.fulfillment_enabled' => false]);
        $legacy = ServiceCategory::create(['kind' => 'game', 'name' => 'GAME A', 'label' => 'GAME A', 'sort_order' => 1, 'is_active' => true]);

        $stats = $this->sync()->apply($this->sync()->plan([$this->row('A1'), $this->row('B1', ['brand' => 'GAME B'])]));

        $this->assertSame(1, $stats['categories']);
        $this->assertSame(1, $stats['categories_activated']);
        $this->assertSame($legacy->id, VipService::where('code', 'A1')->value('service_category_id'));   // kategori lama dipakai ulang
        $this->assertTrue($legacy->fresh()->is_active);                                                  // status kategori lama tidak diubah
        $this->assertTrue(VipService::where('code', 'B1')->first()->serviceCategory->is_active);         // kategori baru + SKU tersedia = tampil
    }

    public function test_new_category_without_any_available_product_stays_inactive(): void
    {
        config(['digiflazz.fulfillment_enabled' => false]);

        $stats = $this->sync()->apply($this->sync()->plan([
            $this->row('E1', ['brand' => 'GAME EMPTY', 'seller_product_status' => false]),                              // kosong di provider
            $this->row('danacek', ['product_name' => 'Cek Nama Pengguna DANA', 'price' => 10, 'category' => 'E-Money', 'brand' => 'DANA']),   // SKU inquiry
        ]));

        $this->assertSame(2, $stats['categories']);
        $this->assertSame(0, $stats['categories_activated']);
        $this->assertFalse(VipService::where('code', 'E1')->first()->serviceCategory->is_active);
        $this->assertFalse(VipService::where('code', 'danacek')->first()->serviceCategory->is_active);
        $this->assertSame(0, ServiceCategory::query()->storefront()->count());
    }

    public function test_category_opening_depends_on_ready_products_only_not_on_sku_order_in_the_catalog(): void
    {
        // SKU pertama kategori kosong, SKU kedua tersedia: kategori tetap harus dibuka.
        $stats = $this->sync()->apply($this->sync()->plan([
            $this->row('M1', ['brand' => 'GAME MIX', 'seller_product_status' => false]),
            $this->row('M2', ['brand' => 'GAME MIX']),
        ]));

        $cat = VipService::where('code', 'M2')->first()->serviceCategory;
        $this->assertSame(1, $stats['categories']);
        $this->assertSame(1, $stats['categories_activated']);
        $this->assertTrue($cat->is_active);
        $this->assertFalse(VipService::where('code', 'M1')->value('is_active'));   // SKU kosong tetap nonaktif
        $this->assertTrue(VipService::where('code', 'M2')->value('is_active'));
    }

    public function test_catalog_is_displayable_whatever_the_fulfillment_flag_but_never_sellable_while_locked(): void
    {
        $rows = [];
        foreach ([false, true] as $i => $flag) {
            config(['digiflazz.fulfillment_enabled' => $flag]);
            $brand = "FLAG {$i}";
            $rows[] = $this->row("F{$i}", ['brand' => $brand]);   // katalog kumulatif: SKU yang hilang dari katalog dianggap habis

            $this->sync()->apply($this->sync()->plan($rows));

            $cat = ServiceCategory::where('name', $brand)->firstOrFail();
            $this->assertTrue($cat->is_active, "kategori harus tampil saat fulfillment_enabled=" . var_export($flag, true));
            $this->get('/')->assertOk()->assertSee($brand);
        }

        // Visibilitas sama di kedua kondisi; yang membedakan hanya izin pembelian.
        config(['digiflazz.fulfillment_enabled' => false]);
        $this->assertSame([], VipService::fulfillableProviders());
        $this->assertSame(2, VipService::query()->displayable()->count());
        $this->assertSame(0, VipService::query()->sellable()->count());
    }

    public function test_admin_disabled_products_and_categories_stay_closed_after_resync(): void
    {
        // 1) SKU yang dinonaktifkan admin + kategori yang dinonaktifkan admin tidak dibuka lagi oleh sync berikutnya.
        $this->sync()->apply($this->sync()->plan([$this->row('A1'), $this->row('A2')]));
        $cat = VipService::where('code', 'A1')->first()->serviceCategory;
        $this->assertTrue($cat->is_active);

        VipService::where('code', 'A1')->update(['is_active' => false]);   // admin menonaktifkan produk
        $cat->update(['is_active' => false]);                              // admin menonaktifkan kategori

        $stats = $this->sync()->apply($this->sync()->plan([$this->row('A1', ['price' => 12000]), $this->row('A2')]));

        $this->assertSame(0, $stats['categories']);
        $this->assertSame(0, $stats['categories_activated']);
        $this->assertFalse($cat->fresh()->is_active);                               // kategori lama tidak disentuh
        $this->assertFalse(VipService::where('code', 'A1')->value('is_active'));    // produk admin tetap nonaktif
        $this->assertSame(12000, (int) VipService::where('code', 'A1')->value('price_basic'));   // harga modal tetap mengikuti provider

        // 2) SKU nonaktif-admin yang belum punya kategori: kategori yang baru terbentuk tidak dibuka karena tidak ada SKU siap.
        VipService::create([
            'kind' => 'game', 'provider' => 'digiflazz', 'code' => 'Z1', 'category' => 'Games', 'name' => 'Produk Z1',
            'price_basic' => 10000, 'margin_type' => 'percent', 'margin_value' => 10, 'status' => 'available', 'is_active' => false,
        ]);

        $stats = $this->sync()->apply($this->sync()->plan([$this->row('A2'), $this->row('Z1', ['brand' => 'GAME Z'])]));

        $this->assertFalse(VipService::where('code', 'Z1')->value('is_active'));    // tidak dibuka otomatis
        $this->assertSame(0, $stats['categories_activated']);
        $this->assertFalse(VipService::where('code', 'Z1')->first()->serviceCategory->is_active);
    }

    public function test_review_catalog_opens_new_categories_only_when_a_ready_sku_remains(): void
    {
        // Nama kategori diturunkan dari kolom `category` SKU (di sync normal diisi dari brand).
        $mk = fn (string $code, string $brand, string $status, bool $active) => VipService::create([
            'kind' => 'game', 'provider' => 'digiflazz', 'code' => $code, 'category' => $brand, 'provider_category' => 'Games',
            'name' => "Produk {$code}", 'price_basic' => 10000, 'margin_type' => 'percent', 'margin_value' => 10,
            'status' => $status, 'is_active' => $active, 'meta' => ['provider_brand' => $brand],
        ]);
        $mk('R1', 'GAME R', 'available', true);   // siap
        $mk('S1', 'GAME S', 'empty', true);       // aktif tetapi kosong di provider: akan dinonaktifkan oleh review

        $report = $this->sync()->reviewCatalog(true);

        $this->assertSame(2, $report['new_categories']);
        $this->assertSame(1, $report['categories_activated']);
        $this->assertTrue(VipService::where('code', 'R1')->first()->serviceCategory->is_active);
        $this->assertFalse(VipService::where('code', 'S1')->first()->serviceCategory->is_active);
        $this->assertFalse(VipService::where('code', 'S1')->value('is_active'));
    }

    public function test_checkout_is_still_rejected_after_sync_opens_the_catalog_while_fulfillment_is_disabled(): void
    {
        Http::fake();
        config([
            'digiflazz.mode' => 'development',
            'digiflazz.fulfillment_enabled' => false,
            'digiflazz.allow_production_transactions' => false,
            'vipayment.enabled' => false,
        ]);

        $this->sync()->apply($this->sync()->plan([$this->row('D1', ['brand' => 'GAME A'])]));
        $svc = VipService::where('code', 'D1')->firstOrFail();

        // Katalog tampil di storefront...
        $this->assertTrue($svc->serviceCategory->is_active);
        $this->get('/')->assertOk()->assertSee('GAME A');
        $this->get('/produk/' . $svc->serviceCategory->slug)->assertOk();

        // ...tetapi tidak bisa dipesan: gerbang backend menolak, tidak ada transaksi, tidak ada request ke provider.
        $account = ManualTransferAccount::create(['bank_name' => 'BCA', 'account_number' => '1234567890', 'account_holder' => 'PT FAVOR', 'is_active' => true, 'sort_order' => 1]);
        PaymentSetting::current()->update(['va_cstore_active' => true, 'qris_active' => true]);

        $this->postJson('/checkout', [
            'service_id' => $svc->id, 'target' => '12345678', 'zone' => '1234', 'name' => 'Budi Santoso',
            'email' => 'budi@gmail.com', 'phone' => '081374928154',
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER, 'payment_channel' => 'manual_transfer',
            'manual_transfer_account_id' => $account->id,
        ])->assertStatus(422);

        $this->assertSame(0, VipTransaction::count());
        Http::assertNothingSent();

        try {
            app(OrderService::class)->draft($svc, ['target' => '12345678', 'zone' => '1234']);
            $this->fail('Pesanan seharusnya ditolak saat fulfillment dinonaktifkan.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('belum dibuka', $e->getMessage());
        }
    }

    public function test_unavailable_and_inquiry_skus_are_created_inactive(): void
    {
        $this->sync()->apply($this->sync()->plan([
            $this->row('E1', ['seller_product_status' => false]),
            $this->row('danacek', ['product_name' => 'Cek Nama Pengguna DANA', 'price' => 10, 'category' => 'E-Money', 'brand' => 'DANA']),
            $this->row('OK1'),
        ]));

        $this->assertFalse(VipService::where('code', 'E1')->value('is_active'));
        $this->assertFalse(VipService::where('code', 'danacek')->value('is_active'));
        $this->assertTrue(VipService::where('code', 'OK1')->value('is_active'));
    }

    public function test_default_margin_10_percent_with_rounding_applies_only_to_digiflazz(): void
    {
        config(['digiflazz.default_margin' => ['type' => 'percent', 'value' => 10.0], 'digiflazz.price_rounding' => 100, 'vipayment.price_rounding' => 0]);
        $vip = VipService::create(['kind' => 'game', 'provider' => 'vipayment', 'code' => 'V9', 'category' => 'Lama', 'name' => 'Lama',
            'price_basic' => 10050, 'status' => 'available', 'is_active' => true, 'margin_type' => 'percent', 'margin_value' => 10]);

        $this->sync()->apply($this->sync()->plan([$this->row('A1', ['price' => 10050])]));

        $this->assertSame(\App\Support\ProgressivePricing::calculateSellPrice(10050, 'game-a'), VipService::where('code', 'A1')->value('sell_price'));
        $this->assertSame(11055, $vip->fresh()->sell_price);                              // VIPayment: tanpa pembulatan, tidak berubah
    }

    public function test_sell_price_has_no_floating_point_overcharge_on_exact_margins(): void
    {
        config(['digiflazz.default_margin' => ['type' => 'percent', 'value' => 10.0], 'digiflazz.price_rounding' => 100]);

        // 12000 x 1,10 dan 6000 x 1,10 adalah kelipatan Rp100 tepat; galat float dulu menaikkannya Rp100.
        $this->sync()->apply($this->sync()->plan([$this->row('X1', ['price' => 12000]), $this->row('X2', ['price' => 6000]), $this->row('X3', ['price' => 11500])]));

        $this->assertSame(\App\Support\ProgressivePricing::calculateSellPrice(12000, 'game-a'), VipService::where('code', 'X1')->value('sell_price'));
        $this->assertSame(\App\Support\ProgressivePricing::calculateSellPrice(6000, 'game-a'), VipService::where('code', 'X2')->value('sell_price'));
        $this->assertSame(\App\Support\ProgressivePricing::calculateSellPrice(11500, 'game-a'), VipService::where('code', 'X3')->value('sell_price'));
    }
}
