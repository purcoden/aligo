<?php

namespace Tests\Feature;

use App\Models\CatalogSyncRun;
use App\Models\Role;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\VipService;
use App\Services\Digiflazz\DigiflazzSyncRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DigiflazzAdminSyncTest extends TestCase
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
            'digiflazz.fulfillment_enabled' => false,   // penjualan tetap terkunci
            'digiflazz.auto_activate_new_skus' => true,
            'digiflazz.credentials.development' => ['username' => 'devuser', 'api_key' => 'secret-dev-key-xyz'],
            'cache.stores.file.path' => sys_get_temp_dir() . '/favor-test-cache-' . static::class,
            'vipayment.not_sellable' => [],
        ]);
        Cache::store('file')->flush();
        Cache::flush();
    }

    /** @param array<string, mixed> $o */
    private function item(string $sku, array $o = []): array
    {
        return $o + [
            'product_name' => "Produk {$sku}", 'category' => 'Games', 'brand' => 'GAME A', 'type' => 'Umum', 'seller_name' => 'PT X', 'price' => 10000,
            'buyer_sku_code' => $sku, 'buyer_product_status' => true, 'seller_product_status' => true, 'unlimited_stock' => true, 'stock' => 0,
            'multi' => true, 'start_cut_off' => '00:00', 'end_cut_off' => '00:00', 'desc' => 'Deskripsi',
        ];
    }

    private function fakeCatalog(array $items): void
    {
        Cache::store('file')->flush();
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['api.digiflazz.com/v1/price-list' => Http::response(['data' => $items])]);
    }

    private function runner(): DigiflazzSyncRunner
    {
        return app(DigiflazzSyncRunner::class);
    }

    public function test_dry_run_writes_nothing_but_reports_and_logs(): void
    {
        $this->fakeCatalog([$this->item('A1'), $this->item('A2'), $this->item('P1', ['category' => 'Pulsa', 'brand' => 'XL'])]);

        $run = $this->runner()->run(true, null, 'cli');

        $this->assertSame('success', $run->status);
        $this->assertSame('dry_run', $run->mode);
        $this->assertSame(3, $run->created);
        $this->assertSame(0, VipService::count());
        $this->assertSame(0, ServiceCategory::count());
        $this->assertSame(3, $run->summary['provider_available']);
        $this->assertSame(1, CatalogSyncRun::count());
        $this->assertNull(CatalogSyncRun::lastApplied());   // dry-run bukan "sinkronisasi terakhir"
    }

    public function test_apply_creates_updates_by_sku_and_is_idempotent(): void
    {
        $this->fakeCatalog([$this->item('A1', ['price' => 10000]), $this->item('A2')]);
        $r1 = $this->runner()->run(false, null, 'cli');
        $this->assertSame([2, 0], [$r1->created, $r1->updated]);
        $this->assertSame(\App\Support\ProgressivePricing::calculateSellPrice(10000, 'game-a'), VipService::where('code', 'A1')->value('sell_price'));

        // SKU lama diperbarui berdasarkan kode: harga modal berubah, tidak ada duplikat.
        $this->fakeCatalog([$this->item('A1', ['price' => 12000]), $this->item('A2'), $this->item('A3')]);
        $r2 = $this->runner()->run(false, null, 'cli');
        $this->assertSame([1, 1], [$r2->created, $r2->updated]);
        $this->assertSame(1, $r2->summary['price_changes']);
        $this->assertSame(3, VipService::where('provider', 'digiflazz')->count());
        $this->assertSame(\App\Support\ProgressivePricing::calculateSellPrice(12000, 'game-a'), VipService::where('code', 'A1')->value('sell_price'));

        // Sinkron ulang tanpa perubahan di provider: tidak ada yang baru/berubah.
        $this->fakeCatalog([$this->item('A1', ['price' => 12000]), $this->item('A2'), $this->item('A3')]);
        $r3 = $this->runner()->run(false, null, 'cli');
        $this->assertSame([0, 0], [$r3->created, $r3->updated]);
        $this->assertNotNull(CatalogSyncRun::lastApplied());
    }

    public function test_admin_curation_is_never_overwritten(): void
    {
        $this->fakeCatalog([$this->item('A1'), $this->item('A2')]);
        $this->runner()->run(false, null, 'cli');

        $cat = ServiceCategory::where('name', 'GAME A')->first();
        $cat->update(['image_path' => '/assets/aligo/catalog/xl.webp', 'image_thumb' => '/assets/aligo/catalog/xl.webp', 'label' => 'Label Kurasi', 'is_active' => true]);
        VipService::where('code', 'A1')->update(['name' => 'Nama Kurasi Admin', 'margin_type' => 'flat', 'margin_value' => 777, 'is_active' => false, 'input_type' => 'uid_zone', 'nominal_group' => 'Kurasi']);

        $this->fakeCatalog([$this->item('A1', ['price' => 20000, 'product_name' => 'Nama Baru Provider']), $this->item('A2')]);
        $this->runner()->run(false, null, 'cli');

        $a1 = VipService::where('code', 'A1')->first();
        $expectedSell = \App\Support\ProgressivePricing::calculateSellPrice(20000, $cat->slug);
        $this->assertSame('Nama Kurasi Admin', $a1->name);                 // nama kurasi dipertahankan
        $this->assertSame('flat', $a1->margin_type);                       // ProgressivePricing flat margin
        $this->assertSame((float) ($expectedSell - 20000), (float) $a1->margin_value);
        $this->assertFalse($a1->is_active);                                // nonaktif manual tidak diaktifkan lagi
        $this->assertSame('uid_zone', $a1->input_type);
        $this->assertSame('Kurasi', $a1->nominal_group);
        $this->assertSame(20000, $a1->price_basic);                        // harga modal tetap mengikuti provider
        $this->assertSame($expectedSell, $a1->sell_price);                 // harga jual mengikuti ProgressivePricing
        $cat->refresh();
        $this->assertSame('/assets/aligo/catalog/xl.webp', $cat->image_path);   // gambar kategori utuh
        $this->assertSame('Label Kurasi', $cat->label);
    }

    public function test_unavailable_and_missing_products_are_marked_not_deleted_and_not_purchasable(): void
    {
        $this->fakeCatalog([$this->item('A1'), $this->item('A2'), $this->item('A3')]);
        $this->runner()->run(false, null, 'cli');
        config(['digiflazz.fulfillment_enabled' => true]);   // tes: pastikan yang tidak tersedia memang tidak "sellable" walau penjualan dibuka

        // A1 dinonaktifkan di provider, A3 hilang dari daftar harga.
        $this->fakeCatalog([$this->item('A1', ['seller_product_status' => false]), $this->item('A2')]);
        $run = $this->runner()->run(false, null, 'cli');

        $this->assertSame(1, $run->summary['became_unavailable']);
        $this->assertSame(1, $run->summary['retired_missing']);
        $this->assertSame(3, VipService::where('provider', 'digiflazz')->count());   // tidak ada yang dihapus
        $this->assertSame('empty', VipService::where('code', 'A1')->value('status'));
        $this->assertSame('empty', VipService::where('code', 'A3')->value('status'));

        $sellable = VipService::sellable()->pluck('code')->all();
        $this->assertSame(['A2'], $sellable);                                          // hanya yang tersedia
        $this->assertSame(['A2'], VipService::displayable()->pluck('code')->all());

        // Provider mengaktifkan lagi A1 dan A3 muncul kembali: status tersedia kembali, tidak ada duplikat.
        $this->fakeCatalog([$this->item('A1'), $this->item('A2'), $this->item('A3')]);
        $back = $this->runner()->run(false, null, 'cli');
        $this->assertSame(2, $back->summary['became_available']);
        $this->assertSame(3, VipService::where('provider', 'digiflazz')->count());
        $this->assertEqualsCanonicalizing(['A1', 'A2', 'A3'], VipService::sellable()->pluck('code')->all());
    }

    public function test_new_product_unavailable_is_created_inactive_and_reactivated_only_if_system_deactivated(): void
    {
        $this->fakeCatalog([$this->item('A1'), $this->item('N1', ['seller_product_status' => false]), $this->item('M1')]);
        $this->runner()->run(false, null, 'cli');
        $this->assertFalse(VipService::where('code', 'N1')->value('is_active'));      // dibuat nonaktif (kosong di provider)

        VipService::where('code', 'M1')->update(['is_active' => false]);              // dinonaktifkan MANUAL oleh admin

        $this->fakeCatalog([$this->item('A1'), $this->item('N1'), $this->item('M1')]);
        $run = $this->runner()->run(false, null, 'cli');

        $this->assertSame(1, $run->summary['reactivated']);
        $this->assertTrue(VipService::where('code', 'N1')->value('is_active'));       // aktif otomatis setelah tersedia
        $this->assertFalse(VipService::where('code', 'M1')->value('is_active'));      // keputusan admin dihormati
    }

    public function test_invalid_rows_are_counted_as_failed_while_valid_rows_still_sync(): void
    {
        $bad = $this->item('BAD1', ['price' => 0]);
        $dup = $this->item('A1');
        $this->fakeCatalog([$this->item('A1'), $dup, $bad, $this->item('A2')]);

        $run = $this->runner()->run(false, null, 'cli');

        $this->assertSame('success', $run->status);
        $this->assertSame(2, $run->failed_rows);                                       // 1 tidak valid + 1 duplikat
        $this->assertSame(2, $run->created);
        $this->assertNull(VipService::where('code', 'BAD1')->first());
        $this->assertNotEmpty($run->summary['failed_examples']);
    }

    public function test_incomplete_provider_response_is_refused_and_changes_nothing(): void
    {
        $many = array_map(fn ($i) => $this->item("S{$i}"), range(1, 30));
        $this->fakeCatalog($many);
        $this->runner()->run(false, null, 'cli');

        $this->fakeCatalog([$this->item('S1'), $this->item('S2')]);   // gangguan: hanya 2 dari 30
        $run = $this->runner()->run(false, null, 'cli');

        $this->assertSame('failed', $run->status);
        $this->assertStringContainsString('tidak lengkap', (string) $run->error);
        $this->assertSame(30, VipService::where('provider', 'digiflazz')->where('status', 'available')->count());   // tidak ada yang ditandai habis
    }

    public function test_provider_error_is_recorded_safely_without_credentials(): void
    {
        Cache::store('file')->flush();
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['*' => Http::response(['data' => ['rc' => '83', 'message' => 'limit']], 200)]);

        $run = $this->runner()->run(false, null, 'cli');

        $this->assertSame('failed', $run->status);
        $this->assertStringContainsString('RC 83', (string) $run->error);
        $this->assertSame(0, VipService::count());

        $dump = json_encode($run->toArray());
        $this->assertStringNotContainsString('secret-dev-key-xyz', $dump);
        $this->assertStringNotContainsString(md5('devuser' . 'secret-dev-key-xyz' . 'pricelist'), $dump);
    }

    public function test_sync_only_calls_price_list_never_transaction_and_respects_the_cache(): void
    {
        $this->fakeCatalog([$this->item('A1')]);
        config(['digiflazz.fulfillment_enabled' => false]);

        $first = $this->runner()->run(true, null, 'cli');
        $second = $this->runner()->run(false, null, 'cli');   // dalam 5 menit: memakai data yang sama, tanpa panggilan API baru

        $this->assertSame('api', $first->source);
        $this->assertSame('cache', $second->source);
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/price-list') && $r['cmd'] === 'prepaid');
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'transaction') || str_contains($r->url(), 'cek-saldo'));
        $this->assertSame([], VipService::fulfillableProviders());   // penjualan tetap terkunci
        $this->assertSame(0, \App\Models\VipTransaction::count());
    }

    public function test_concurrent_sync_is_skipped_by_lock(): void
    {
        $this->fakeCatalog([$this->item('A1')]);
        $lock = Cache::lock('digiflazz-catalog-sync', 60);
        $this->assertTrue($lock->get());

        $run = $this->runner()->run(false, null, 'cli');
        $lock->release();

        $this->assertSame('skipped', $run->status);
        $this->assertSame(0, VipService::count());
        Http::assertNothingSent();
    }

    // ------------------------------------------------------------ halaman admin

    private function admin(array $perms): User
    {
        $role = Role::create(['name' => 'Administrator']);
        $moduleId = DB::table('modules')->where('slug', 'services')->value('id')
            ?: DB::table('modules')->insertGetId(['name' => 'Layanan', 'slug' => 'services', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('role_permissions')->insert(['role_id' => $role->id, 'module_id' => $moduleId, 'created_at' => now(), 'updated_at' => now()] + $perms);

        return User::factory()->create(['role_id' => $role->id, 'name' => 'Admin Sinkron']);
    }

    public function test_admin_page_preview_sync_button_summary_and_audit_trail(): void
    {
        $admin = $this->admin(['can_view' => 1, 'can_create' => 1, 'can_edit' => 1, 'can_delete' => 1]);
        $this->fakeCatalog([$this->item('A1'), $this->item('A2', ['seller_product_status' => false])]);

        // Halaman terpisah dihapus: GET lama dialihkan; tombol Sinkronisasi ada di halaman Layanan, tombol Margin Kategori tidak lagi ada.
        $this->actingAs($admin)->get('/admin/digiflazz-sync')->assertRedirect(route('services.index', 'game'));
        foreach (['game', 'prepaid', 'social'] as $kind) {
            $this->actingAs($admin)->get(route('services.index', $kind))->assertOk()
                ->assertSee('onclick="syncCatalog()"', false)->assertDontSee('Margin Kategori')->assertDontSee('openBulkMarginModal');
        }

        $pre = $this->actingAs($admin)->postJson('/admin/digiflazz-sync/preview')->assertOk()->assertJson(['ok' => true, 'run' => ['mode' => 'dry_run']]);
        $this->assertSame(0, VipService::count());                                    // pratinjau tidak menyimpan
        $this->assertSame(2, $pre->json('run.summary.created'));

        $run = $this->actingAs($admin)->postJson('/admin/digiflazz-sync/run')->assertOk()->assertJson(['ok' => true, 'run' => ['mode' => 'apply']]);
        $s = $run->json('run.summary');
        $this->assertSame(2, $s['created']);
        $this->assertSame(1, $s['provider_available']);
        $this->assertSame(1, $s['provider_unavailable']);
        $this->assertSame(2, VipService::count());
        $this->assertContains('GAME A', $s['new_categories']);

        // Waktu sinkronisasi terakhir tampil di halaman Layanan; audit tercatat per admin.
        $this->actingAs($admin)->get(route('services.index', 'game'))->assertOk()->assertDontSee('belum pernah disinkronkan');
        $this->assertSame(2, CatalogSyncRun::where('triggered_by', $admin->id)->count());
        $this->assertDatabaseHas('activity_logs', ['activity' => 'Sync Digiflazz', 'user_id' => $admin->id]);
        $this->assertDatabaseHas('activity_logs', ['activity' => 'Pratinjau Sync Digiflazz', 'user_id' => $admin->id]);
    }

    public function test_sync_button_endpoint_on_services_page_syncs_catalog_and_keeps_history(): void
    {
        $admin = $this->admin(['can_view' => 1, 'can_create' => 1, 'can_edit' => 1, 'can_delete' => 1]);
        $this->fakeCatalog([$this->item('B1'), $this->item('B2')]);

        $this->actingAs($admin)->postJson(route('services.sync', 'prepaid'))
            ->assertOk()->assertJsonPath('summary.created', 2);

        $this->assertSame(2, VipService::count());
        $this->assertSame(1, CatalogSyncRun::where('triggered_by', $admin->id)->where('mode', 'apply')->count());
        $this->assertDatabaseHas('activity_logs', ['activity' => 'Sync Digiflazz', 'user_id' => $admin->id]);
    }

    public function test_viewer_cannot_run_sync_and_guest_is_redirected(): void
    {
        $viewer = $this->admin(['can_view' => 1, 'can_create' => 0, 'can_edit' => 0, 'can_delete' => 0]);
        $this->fakeCatalog([$this->item('A1')]);

        $html = $this->actingAs($viewer)->get(route('services.index', 'game'))->assertOk()->getContent();
        $this->assertStringNotContainsString('onclick="syncCatalog()"', $html);   // tombol tidak dirender untuk viewer
        $this->actingAs($viewer)->postJson(route('services.sync', 'game'))->assertRedirect(route('dashboard'));
        // Dari halaman (fetch + X-Requested-With) ditolak 403; tanpa header itu middleware mengalihkan ke dashboard. Keduanya tidak menjalankan apa pun.
        $this->actingAs($viewer)->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->postJson('/admin/digiflazz-sync/run')->assertStatus(403);
        $this->actingAs($viewer)->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->postJson('/admin/digiflazz-sync/preview')->assertStatus(403);
        $this->flushHeaders();
        $this->actingAs($viewer)->postJson('/admin/digiflazz-sync/run')->assertRedirect(route('dashboard'));
        Http::assertNothingSent();
        $this->assertSame(0, VipService::count());

        \Illuminate\Support\Facades\Auth::logout();
        $this->get('/admin/digiflazz-sync')->assertRedirect('/admin/login');
        $this->post(route('services.sync', 'game'))->assertRedirect('/admin/login');
        $this->post('/admin/digiflazz-sync/run')->assertRedirect('/admin/login');
    }

    public function test_sync_failure_is_shown_to_admin_without_leaking_anything(): void
    {
        $admin = $this->admin(['can_view' => 1, 'can_create' => 1, 'can_edit' => 1, 'can_delete' => 1]);
        Cache::store('file')->flush();
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['*' => Http::response(['data' => ['rc' => '41', 'message' => 'Signature salah']], 400)]);

        $res = $this->actingAs($admin)->postJson('/admin/digiflazz-sync/run')->assertStatus(422)->assertJson(['ok' => false, 'status' => 'failed']);

        $this->assertStringContainsString('RC 41', $res->json('message'));
        $this->assertStringNotContainsString('secret-dev-key-xyz', $res->getContent());
        $this->assertSame(0, VipService::count());
    }

    public function test_updated_count_ignores_last_synced_at_only_changes(): void
    {
        $this->fakeCatalog([$this->item('A1'), $this->item('A2'), $this->item('A3')]);
        $this->runner()->run(false, null, 'cli');

        $this->fakeCatalog([$this->item('A1'), $this->item('A2'), $this->item('A3', ['price' => 15000])]);
        $run = $this->runner()->run(false, null, 'cli');

        $this->assertSame(1, $run->updated);        // hanya A3 yang benar-benar berubah
        $this->assertSame(1, $run->summary['price_changes']);
        $this->assertSame(2, $run->summary['unchanged']);
    }
}
