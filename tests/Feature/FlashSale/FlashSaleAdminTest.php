<?php

namespace Tests\Feature\FlashSale;

use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * Panel admin Flash Sale: otorisasi per aksi (checkAccess:flash-sales,*),
 * validasi harga/kuota, dan mass assignment. Halaman HTML-nya tidak dirender
 * di sini (layout admin menarik banyak tabel); yang diuji adalah aksi tulis
 * dan endpoint pencarian JSON.
 */
class FlashSaleAdminTest extends TestCase
{
    use BuildsPaymentFixtures;

    private const FULL = 1;
    private const VIEW_ONLY = 2;
    private const NONE = 3;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['activity_logs', 'role_permissions', 'modules', 'users', 'roles'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('roles', function (Blueprint $t) { $t->id(); $t->string('name')->unique(); $t->timestamps(); });
        Schema::create('modules', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('slug'); $t->timestamps(); });
        Schema::create('role_permissions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('role_id');
            $t->unsignedBigInteger('module_id');
            $t->boolean('can_view')->default(false);
            $t->boolean('can_create')->default(false);
            $t->boolean('can_edit')->default(false);
            $t->boolean('can_delete')->default(false);
            $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('role_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone', 15)->nullable();
            $t->timestamp('email_verified_at')->nullable();
            $t->string('password');
            $t->rememberToken();
            $t->timestamps();
        });
        Schema::create('activity_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('activity');
            $t->text('description')->nullable();
            $t->string('ip_address')->nullable();
            $t->timestamps();
        });
        Schema::create('service_categories', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->string('label')->nullable();
            $t->string('slug')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('vip_services', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 16)->default('game');
            $t->unsignedBigInteger('service_category_id')->nullable();
            $t->string('code', 64);
            $t->string('category')->nullable();
            $t->string('name')->nullable();
            $t->json('meta')->nullable();
            $t->unsignedInteger('price_basic')->default(0);
            $t->unsignedInteger('price_premium')->default(0);
            $t->unsignedInteger('price_special')->default(0);
            $t->unsignedInteger('sell_price')->default(0);
            $t->string('status', 16)->default('available');
            $t->boolean('is_active')->default(true);
            $t->string('margin_type', 10)->nullable();
            $t->decimal('margin_value', 8, 2)->nullable();
            $t->timestamps();
        });
        $this->buildFlashSaleSchema();

        // Dibaca FlashSalePricing untuk menghitung terjual (halaman storefront / tes status nonaktif).
        Schema::create('vip_transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('flash_sale_item_id')->nullable();
            $t->string('status', 20)->nullable();
            $t->string('payment_status', 30)->nullable();
            $t->string('payment_group', 20)->nullable();
            $t->string('payment_gateway', 30)->nullable();
            $t->string('trx_id', 64)->nullable();
            $t->timestamp('payment_expired_at')->nullable();
            $t->timestamps();
        });

        foreach ([self::FULL => 'Administrator', self::VIEW_ONLY => 'Viewer', self::NONE => 'Nobody'] as $id => $name) {
            DB::table('roles')->insert(['id' => $id, 'name' => $name]);
        }
        DB::table('modules')->insert(['id' => 1, 'name' => 'Flash Sales', 'slug' => 'flash-sales']);
        $this->grant(self::FULL, 'vced');
        $this->grant(self::VIEW_ONLY, 'v');

        DB::table('vip_services')->insert([
            ['id' => 1, 'kind' => 'game', 'code' => 'ML5', 'category' => 'Mobile Legends', 'name' => '5 Diamonds', 'meta' => null, 'price_basic' => 10000, 'sell_price' => 11000],
            ['id' => 2, 'kind' => 'social', 'code' => 'IG1', 'category' => 'Instagram', 'name' => 'Followers', 'meta' => null, 'price_basic' => 1000, 'sell_price' => 1500],
            ['id' => 3, 'kind' => 'game', 'code' => 'JK1', 'category' => 'Joki', 'name' => 'Joki Rank', 'meta' => json_encode(['joki' => true]), 'price_basic' => 1000, 'sell_price' => 2000],
        ]);
    }

    private function grant(int $roleId, string $flags): void
    {
        DB::table('role_permissions')->insert([
            'role_id' => $roleId, 'module_id' => 1,
            'can_view' => str_contains($flags, 'v'), 'can_create' => str_contains($flags, 'c'),
            'can_edit' => str_contains($flags, 'e'), 'can_delete' => str_contains($flags, 'd'),
        ]);
    }

    private function user(int $roleId): User
    {
        return User::withoutEvents(fn() => User::create([
            'name' => 'U' . $roleId, 'email' => "u{$roleId}@aligo.test", 'role_id' => $roleId, 'password' => 'password-123',
        ]));
    }

    private function sale(): FlashSale
    {
        return FlashSale::create(['title' => 'S', 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'is_active' => true]);
    }

    /** @return array<string, mixed> */
    private function itemBody(array $override = []): array
    {
        return array_merge([
            'vip_service_id' => 1, 'promo_price' => 8000, 'compare_at_price' => 12000,
            'quota' => 10, 'sold_offset' => 0, 'is_active' => 1,
        ], $override);
    }

    public function test_guests_and_roles_without_access_cannot_use_any_write_action(): void
    {
        $sale = $this->sale();
        $item = FlashSaleItem::create(['flash_sale_id' => $sale->id, 'vip_service_id' => 1, 'promo_price' => 8000, 'compare_at_price' => 12000, 'quota' => 5]);

        $calls = [
            fn($t) => $t->post(route('flash-sales.store'), ['title' => 'X', 'starts_at' => '2030-01-01 10:00', 'ends_at' => '2030-01-02 10:00']),
            fn($t) => $t->put(route('flash-sales.update', $sale), ['title' => 'Hacked', 'starts_at' => '2030-01-01 10:00', 'ends_at' => '2030-01-02 10:00']),
            fn($t) => $t->patch(route('flash-sales.toggle', $sale)),
            fn($t) => $t->delete(route('flash-sales.destroy', $sale)),
            fn($t) => $t->post(route('flash-sales.items.store', $sale), $this->itemBody(['vip_service_id' => 1])),
            fn($t) => $t->put(route('flash-sales.items.update', [$sale, $item]), $this->itemBody(['promo_price' => 1])),
            fn($t) => $t->postJson(route('flash-sales.items.pick', $sale), ['vip_service_id' => 1]),
            fn($t) => $t->patch(route('flash-sales.items.toggle', [$sale, $item])),
            fn($t) => $t->delete(route('flash-sales.items.destroy', [$sale, $item])),
        ];

        // Tamu (JSON = 401, form biasa = redirect ke login)
        foreach ($calls as $call) {
            $this->assertContains($call($this)->getStatusCode(), [302, 401]);
        }

        // View-only & tanpa izin: semua ditolak, tidak ada yang berubah.
        foreach ([self::VIEW_ONLY, self::NONE] as $roleId) {
            $user = $this->user($roleId);
            $this->flushSession(); // sesi lama membawa hash password user sebelumnya (auth.session)
            foreach ($calls as $call) {
                $call($this->actingAs($user))->assertRedirect(route('dashboard'));
            }
        }

        $this->assertSame('S', $sale->fresh()->title);
        $this->assertTrue($sale->fresh()->is_active);
        $this->assertSame(8000, $item->fresh()->promo_price);
        $this->assertSame(1, FlashSale::count());
        $this->assertSame(1, FlashSaleItem::count());
    }

    public function test_read_pages_require_view_access(): void
    {
        $this->actingAs($this->user(self::NONE))
            ->get(route('flash-sales.services.search', ['q' => 'dia']))
            ->assertRedirect(route('dashboard'));
    }

    public function test_administrator_can_create_update_toggle_and_delete(): void
    {
        $this->actingAs($this->user(self::FULL));

        $this->post(route('flash-sales.store'), [
            'title' => '  Flash Jumat  ', 'starts_at' => '2030-01-01 10:00', 'ends_at' => '2030-01-02 10:00', 'is_active' => 1,
            'created_by' => 999, 'id' => 77,
        ])->assertRedirect();

        $sale = FlashSale::firstOrFail();
        $this->assertSame('Flash Jumat', $sale->title);
        $this->assertSame(auth()->id(), (int) $sale->created_by, 'created_by dari sesi, bukan dari input');
        $this->assertNotSame(77, $sale->id);

        $this->put(route('flash-sales.update', $sale), [
            'title' => 'Baru', 'starts_at' => '2030-01-01 10:00', 'ends_at' => '2030-01-03 10:00', 'is_active' => 0,
        ])->assertSessionHasNoErrors();
        $this->assertSame('Baru', $sale->fresh()->title);
        $this->assertFalse($sale->fresh()->is_active);

        $this->patch(route('flash-sales.toggle', $sale))->assertRedirect();
        $this->assertTrue($sale->fresh()->is_active);

        $this->delete(route('flash-sales.destroy', $sale))->assertRedirect(route('flash-sales.index'));
        $this->assertSame(0, FlashSale::count());
    }

    public function test_period_must_end_after_it_starts(): void
    {
        $this->actingAs($this->user(self::FULL))
            ->post(route('flash-sales.store'), ['title' => 'X', 'starts_at' => '2030-01-02 10:00', 'ends_at' => '2030-01-01 10:00'])
            ->assertSessionHasErrors('ends_at');

        $this->assertSame(0, FlashSale::count());
    }

    public function test_item_crud_with_validation(): void
    {
        $this->actingAs($this->user(self::FULL));
        $sale = $this->sale();

        $this->post(route('flash-sales.items.store', $sale), $this->itemBody())->assertSessionHasNoErrors();
        $item = FlashSaleItem::firstOrFail();
        $this->assertSame([8000, 12000, 10], [$item->promo_price, $item->compare_at_price, $item->quota]);

        // Produk yang sama dua kali di Flash Sale yang sama
        $this->post(route('flash-sales.items.store', $sale), $this->itemBody())->assertSessionHasErrors('vip_service_id');
        // Harga coret harus di atas promo
        $this->post(route('flash-sales.items.store', $sale), $this->itemBody(['vip_service_id' => 3, 'compare_at_price' => 8000]))->assertSessionHasErrors('compare_at_price');
        // Promo lebih mahal dari harga jual normal saat ini (11.000) tidak akan pernah berlaku: ditolak
        $this->put(route('flash-sales.items.update', [$sale, $item]), $this->itemBody(['promo_price' => 11001, 'compare_at_price' => 15000]))->assertSessionHasErrors('promo_price');
        // Kuota / terjual awal
        $this->put(route('flash-sales.items.update', [$sale, $item]), $this->itemBody(['quota' => 0]))->assertSessionHasErrors('quota');
        $this->put(route('flash-sales.items.update', [$sale, $item]), $this->itemBody(['quota' => 5, 'sold_offset' => 6]))->assertSessionHasErrors('sold_offset');
        $this->assertSame(8000, $item->fresh()->promo_price);

        $this->put(route('flash-sales.items.update', [$sale, $item]), $this->itemBody(['promo_price' => 7000, 'quota' => 20, 'sort_order' => 3, 'is_active' => 0]))->assertSessionHasNoErrors();
        $item->refresh();
        $this->assertSame([7000, 20, 3, false], [$item->promo_price, $item->quota, $item->sort_order, $item->is_active]);

        $this->patch(route('flash-sales.items.toggle', [$sale, $item]));
        $this->assertTrue($item->fresh()->is_active);

        $this->delete(route('flash-sales.items.destroy', [$sale, $item]));
        $this->assertSame(0, FlashSaleItem::count());
    }

    public function test_only_game_and_prepaid_non_joki_services_can_be_added(): void
    {
        $this->actingAs($this->user(self::FULL));
        $sale = $this->sale();

        $this->post(route('flash-sales.items.store', $sale), $this->itemBody(['vip_service_id' => 2, 'promo_price' => 1000, 'compare_at_price' => 2000]))
            ->assertSessionHasErrors('vip_service_id');
        $this->post(route('flash-sales.items.store', $sale), $this->itemBody(['vip_service_id' => 3, 'promo_price' => 1500, 'compare_at_price' => 2500]))
            ->assertSessionHasErrors('vip_service_id');

        $this->assertSame(0, FlashSaleItem::count());
    }

    public function test_item_actions_cannot_cross_flash_sales(): void
    {
        $this->actingAs($this->user(self::FULL));
        $a = $this->sale();
        $b = $this->sale();
        $item = FlashSaleItem::create(['flash_sale_id' => $a->id, 'vip_service_id' => 1, 'promo_price' => 8000, 'compare_at_price' => 12000, 'quota' => 5]);

        $this->put(route('flash-sales.items.update', [$b, $item]), $this->itemBody(['promo_price' => 100]))->assertNotFound();
        $this->delete(route('flash-sales.items.destroy', [$b, $item]))->assertNotFound();
        $this->assertSame(8000, $item->fresh()->promo_price);
    }

    public function test_item_mass_assignment_cannot_move_or_retarget_an_item(): void
    {
        $this->actingAs($this->user(self::FULL));
        $a = $this->sale();
        $b = $this->sale();
        $item = FlashSaleItem::create(['flash_sale_id' => $a->id, 'vip_service_id' => 1, 'promo_price' => 8000, 'compare_at_price' => 12000, 'quota' => 5]);

        $this->put(route('flash-sales.items.update', [$a, $item]), $this->itemBody(['flash_sale_id' => $b->id, 'vip_service_id' => 2, 'id' => 99]));

        $item->refresh();
        $this->assertSame($a->id, $item->flash_sale_id);
        $this->assertSame(1, $item->vip_service_id);
    }

    // ------------------------------------------------------------------
    // Picker produk (UX tambah produk)
    // ------------------------------------------------------------------

    private function seedCatalog(): void
    {
        DB::table('service_categories')->insert([
            ['id' => 1, 'name' => 'Mobile Legends', 'label' => 'Mobile Legends', 'slug' => 'ml'],
            ['id' => 2, 'name' => 'Free Fire', 'label' => 'Free Fire', 'slug' => 'ff'],
        ]);
        DB::table('vip_services')->where('id', 1)->update(['service_category_id' => 1]);
        DB::table('vip_services')->insert([
            ['id' => 4, 'kind' => 'game', 'service_category_id' => 2, 'code' => 'FF1', 'category' => 'Free Fire', 'name' => '70 Diamonds', 'meta' => null, 'price_basic' => 9000, 'sell_price' => 10000, 'status' => 'available', 'is_active' => 1],
            ['id' => 5, 'kind' => 'prepaid', 'service_category_id' => 2, 'code' => 'PP1', 'category' => 'Free Fire', 'name' => 'Voucher 140 Diamonds', 'meta' => null, 'price_basic' => 18000, 'sell_price' => 20000, 'status' => 'available', 'is_active' => 1],
            ['id' => 6, 'kind' => 'game', 'service_category_id' => 2, 'code' => 'FF-OUT', 'category' => 'Free Fire', 'name' => '1000 Diamonds Habis', 'meta' => null, 'price_basic' => 90000, 'sell_price' => 100000, 'status' => 'empty', 'is_active' => 1],
            ['id' => 7, 'kind' => 'game', 'service_category_id' => 2, 'code' => 'FF-OFF', 'category' => 'Free Fire', 'name' => '5 Diamonds Nonaktif', 'meta' => null, 'price_basic' => 900, 'sell_price' => 1000, 'status' => 'available', 'is_active' => 0],
            ['id' => 8, 'kind' => 'game', 'service_category_id' => 2, 'code' => 'FF-1RP', 'category' => 'Free Fire', 'name' => 'Rp1 Diamonds', 'meta' => null, 'price_basic' => 1, 'sell_price' => 1, 'status' => 'available', 'is_active' => 1],
        ]);
    }

    private function names(array $rows): array
    {
        return array_column($rows, 'code');
    }

    public function test_picker_search_requires_a_query_or_a_category_and_filters_by_both(): void
    {
        $this->actingAs($this->user(self::FULL));
        $this->seedCatalog();

        $url = fn(array $q) => route('flash-sales.services.search', $q);

        $this->getJson($url([]))->assertStatus(422);
        $this->getJson($url(['q' => 'a']))->assertStatus(422);

        // Hanya kategori: semua produk sah di kategori itu (game + prepaid), tanpa yang habis/nonaktif/Rp1.
        $byCat = $this->getJson($url(['category_id' => 2]))->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(['FF1', 'PP1'], $this->names($byCat));
        $this->assertSame('Free Fire', $byCat[0]['game']);

        // Nama/kode + kategori digabung.
        $this->assertSame(['FF1'], $this->names($this->getJson($url(['q' => '70', 'category_id' => 2]))->json('data')));
        $this->assertSame([], $this->getJson($url(['q' => '70', 'category_id' => 1]))->json('data'));
        $this->assertSame(['PP1'], $this->names($this->getJson($url(['q' => 'pp1']))->json('data')));
        $this->assertSame(['ML5'], $this->names($this->getJson($url(['q' => 'ML5']))->json('data')));

        // Kategori tidak ada ditolak.
        $this->getJson($url(['category_id' => 999]))->assertStatus(422);
    }

    public function test_picker_hides_products_already_in_the_flash_sale(): void
    {
        $this->actingAs($this->user(self::FULL));
        $this->seedCatalog();
        $sale = $this->sale();
        $other = $this->sale();
        FlashSaleItem::create(['flash_sale_id' => $sale->id, 'vip_service_id' => 4, 'promo_price' => 8000, 'compare_at_price' => 10000, 'quota' => 5]);
        FlashSaleItem::create(['flash_sale_id' => $other->id, 'vip_service_id' => 5, 'promo_price' => 15000, 'compare_at_price' => 20000, 'quota' => 5]);

        $rows = $this->getJson(route('flash-sales.services.search', ['category_id' => 2, 'flash_sale' => $sale->id]))->json('data');

        // FF1 sudah dipilih di Flash Sale ini -> hilang; PP1 hanya ada di Flash Sale lain -> tetap muncul.
        $this->assertSame(['PP1'], $this->names($rows));
        $this->assertEqualsCanonicalizing(['FF1', 'PP1'], $this->names($this->getJson(route('flash-sales.services.search', ['category_id' => 2]))->json('data')));
    }

    public function test_picking_a_product_adds_it_inactive_with_safe_defaults_and_returns_its_row(): void
    {
        $this->actingAs($this->user(self::FULL));
        $this->seedCatalog();
        $sale = $this->sale();

        $r = $this->postJson(route('flash-sales.items.pick', $sale), ['vip_service_id' => 1])->assertStatus(201);
        $item = FlashSaleItem::firstOrFail();

        // Defaults aman: promo 10% di bawah harga jual, coret = harga jual, NONAKTIF (tidak tayang sebelum diatur).
        $this->assertSame([1, 9900, 11000, 100, 0, 1, false], [$item->vip_service_id, $item->promo_price, $item->compare_at_price, $item->quota, $item->sold_offset, $item->sort_order, $item->is_active]);
        $this->assertTrue($item->promo_price < 11000, 'promo selalu lebih murah dari harga jual');

        // Respons memuat baris siap-sisip yang sama dengan halaman edit (compact, hanya produk ini).
        $html = $r->json('html');
        $this->assertStringContainsString('data-role="flash-item-row"', $html);
        $this->assertStringContainsString('5 Diamonds', $html);
        $this->assertStringContainsString('name="promo_price"', $html);
        $this->assertStringContainsString('value="9900"', $html);
        $this->assertStringContainsString(route('flash-sales.items.update', [$sale, $item]), $html);
        $this->assertSame(1, substr_count($html, 'data-role="flash-item-row"'), 'tidak ada baris/slot kosong tambahan');

        // Berurutan: produk berikutnya mendapat urutan berikutnya.
        $this->postJson(route('flash-sales.items.pick', $sale), ['vip_service_id' => 4])->assertStatus(201);
        $this->assertSame([1, 2], FlashSaleItem::orderBy('id')->pluck('sort_order')->all());
        $this->assertSame(2, FlashSaleItem::count());
    }

    public function test_picking_rejects_duplicates_and_products_that_cannot_join(): void
    {
        $this->actingAs($this->user(self::FULL));
        $this->seedCatalog();
        $sale = $this->sale();

        $this->postJson(route('flash-sales.items.pick', $sale), ['vip_service_id' => 1])->assertStatus(201);
        $this->postJson(route('flash-sales.items.pick', $sale), ['vip_service_id' => 1])->assertStatus(422)->assertJsonValidationErrors('vip_service_id');

        foreach ([2 => 'sosmed', 3 => 'joki', 6 => 'habis', 7 => 'nonaktif', 8 => 'Rp1', 999 => 'tidak ada'] as $id => $why) {
            $this->postJson(route('flash-sales.items.pick', $sale), ['vip_service_id' => $id])->assertStatus(422, $why);
        }
        $this->postJson(route('flash-sales.items.pick', $sale), [])->assertStatus(422);

        $this->assertSame(1, FlashSaleItem::count());
    }

    public function test_picked_item_can_be_edited_activated_and_deleted_and_stays_off_the_storefront_until_active(): void
    {
        $this->actingAs($this->user(self::FULL));
        $this->seedCatalog();
        $sale = $this->sale();
        $this->postJson(route('flash-sales.items.pick', $sale), ['vip_service_id' => 1])->assertStatus(201);
        $item = FlashSaleItem::firstOrFail();

        // Nonaktif: tidak ada promo yang berlaku (FlashSalePricing = sumber kebenaran).
        $svc = \App\Models\VipService::findOrFail(1);
        $this->assertTrue(app(\App\Services\FlashSale\FlashSalePricing::class)->itemsFor(collect([$svc]))->isEmpty());

        $this->put(route('flash-sales.items.update', [$sale, $item]), $this->itemBody(['vip_service_id' => 1, 'promo_price' => 8000, 'compare_at_price' => 12000, 'quota' => 30, 'sold_offset' => 2, 'sort_order' => 4, 'is_active' => 1]))->assertSessionHasNoErrors();
        $item->refresh();
        $this->assertSame([8000, 12000, 30, 2, 4, true], [$item->promo_price, $item->compare_at_price, $item->quota, $item->sold_offset, $item->sort_order, $item->is_active]);
        $this->assertSame(8000, app(\App\Services\FlashSale\FlashSalePricing::class)->itemsFor(collect([$svc]))->get(1)?->promo_price);

        $this->delete(route('flash-sales.items.destroy', [$sale, $item]))->assertRedirect();
        $this->assertSame(0, FlashSaleItem::count());

        // Setelah dihapus, produk muncul lagi di picker.
        $rows = $this->getJson(route('flash-sales.services.search', ['q' => 'ML5', 'flash_sale' => $sale->id]))->json('data');
        $this->assertSame(['ML5'], $this->names($rows));
    }

    public function test_item_row_partial_renders_one_compact_row_with_the_editable_fields(): void
    {
        $this->seedCatalog();
        $sale = $this->sale();
        $item = FlashSaleItem::create(['flash_sale_id' => $sale->id, 'vip_service_id' => 4, 'promo_price' => 9000, 'compare_at_price' => 10000, 'quota' => 25, 'sold_offset' => 3, 'sort_order' => 2, 'is_active' => true]);
        $item->load('service.serviceCategory');

        $html = view('flash-sales.partials.item-row', ['sale' => $sale, 'item' => $item, 'live' => collect([$item->id => 4]), 'canEdit' => true, 'canDelete' => true])->render();

        foreach (['promo_price', 'compare_at_price', 'quota', 'sold_offset', 'sort_order', 'is_active'] as $field) {
            $this->assertStringContainsString('name="' . $field . '"', $html);
        }
        $this->assertStringContainsString('Free Fire', $html);
        $this->assertStringContainsString('7 / 25', $html, 'terjual = awal 3 + 4 pesanan hidup');
        $this->assertStringContainsString('data-service-id="4"', $html);

        $readOnly = view('flash-sales.partials.item-row', ['sale' => $sale, 'item' => $item, 'live' => collect(), 'canEdit' => false, 'canDelete' => false])->render();
        $this->assertStringContainsString('disabled', $readOnly);
        $this->assertStringNotContainsString('title="Hapus"', $readOnly);
    }

    public function test_service_search_returns_only_eligible_services(): void
    {
        $this->actingAs($this->user(self::FULL));

        $this->getJson(route('flash-sales.services.search', ['q' => 'a']))->assertStatus(422);

        $rows = $this->getJson(route('flash-sales.services.search', ['q' => 'Diamonds']))->assertOk()->json('data');
        $this->assertSame([1], array_column($rows, 'id'));

        $this->assertSame([], $this->getJson(route('flash-sales.services.search', ['q' => 'Followers']))->json('data'), 'social tidak bisa dipilih');
        $this->assertSame([], $this->getJson(route('flash-sales.services.search', ['q' => 'Joki']))->json('data'), 'joki tidak bisa dipilih');
    }

    public function test_promo_may_equal_normal_price_but_not_exceed_it_and_compare_at_must_exceed_promo(): void
    {
        $this->actingAs($this->user(1));
        $sale = $this->sale();

        $this->post(route('flash-sales.items.store', $sale), $this->itemBody(['promo_price' => 11001, 'compare_at_price' => 12000]))->assertSessionHasErrors('promo_price');
        $this->post(route('flash-sales.items.store', $sale), $this->itemBody(['promo_price' => 11000, 'compare_at_price' => 11000]))->assertSessionHasErrors('compare_at_price');
        $this->post(route('flash-sales.items.store', $sale), $this->itemBody(['promo_price' => 11000, 'compare_at_price' => 12000]))->assertSessionHasNoErrors();

        $item = FlashSaleItem::firstOrFail();
        $this->assertSame(11000, $item->promo_price);
        $this->assertSame(12000, $item->compare_at_price);
        $this->assertSame(11000, (int) DB::table('vip_services')->where('id', 1)->value('sell_price'), 'harga jual normal tidak disentuh');
    }

    public function test_item_row_shows_cost_normal_price_margin_and_below_cost_warning(): void
    {
        $this->seedCatalog();
        DB::table('vip_services')->where('id', 4)->update(['price_basic' => 48000, 'sell_price' => 50600]);
        $sale = $this->sale();
        $item = FlashSaleItem::create(['flash_sale_id' => $sale->id, 'vip_service_id' => 4, 'promo_price' => 50600, 'compare_at_price' => 52000, 'quota' => 5, 'sold_offset' => 0, 'sort_order' => 1, 'is_active' => true]);
        $item->load('service.serviceCategory');
        $vars = ['sale' => $sale, 'live' => collect(), 'canEdit' => true, 'canDelete' => true];

        $html = view('flash-sales.partials.item-row', $vars + ['item' => $item])->render();
        $this->assertStringContainsString('Modal Rp 48.000', $html);
        $this->assertStringContainsString('Jual normal Rp 50.600', $html);
        $this->assertStringContainsString('Margin Rp 2.600 / 5,14%', $html);
        $this->assertStringNotContainsString('di bawah modal', $html);
        $this->assertStringContainsString('name="compare_at_price"', $html);

        $item->update(['promo_price' => 47000]);
        $html = view('flash-sales.partials.item-row', $vars + ['item' => $item->fresh('service')])->render();
        $this->assertStringContainsString('di bawah modal', $html);
        $this->assertStringContainsString('Margin Rp 2.600 / 5,14%', $html, 'margin tetap dari modal vs jual normal, bukan promo/coret');
    }
}
