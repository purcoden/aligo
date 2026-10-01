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
            'vip_service_id' => 1, 'promo_price' => 8000, 'original_price' => 12000,
            'quota' => 10, 'sold_offset' => 0, 'is_active' => 1,
        ], $override);
    }

    public function test_guests_and_roles_without_access_cannot_use_any_write_action(): void
    {
        $sale = $this->sale();
        $item = FlashSaleItem::create(['flash_sale_id' => $sale->id, 'vip_service_id' => 1, 'promo_price' => 8000, 'original_price' => 12000, 'quota' => 5]);

        $calls = [
            fn($t) => $t->post(route('flash-sales.store'), ['title' => 'X', 'starts_at' => '2030-01-01 10:00', 'ends_at' => '2030-01-02 10:00']),
            fn($t) => $t->put(route('flash-sales.update', $sale), ['title' => 'Hacked', 'starts_at' => '2030-01-01 10:00', 'ends_at' => '2030-01-02 10:00']),
            fn($t) => $t->patch(route('flash-sales.toggle', $sale)),
            fn($t) => $t->delete(route('flash-sales.destroy', $sale)),
            fn($t) => $t->post(route('flash-sales.items.store', $sale), $this->itemBody(['vip_service_id' => 1])),
            fn($t) => $t->put(route('flash-sales.items.update', [$sale, $item]), $this->itemBody(['promo_price' => 1])),
            fn($t) => $t->patch(route('flash-sales.items.toggle', [$sale, $item])),
            fn($t) => $t->delete(route('flash-sales.items.destroy', [$sale, $item])),
        ];

        // Tamu
        foreach ($calls as $call) {
            $call($this)->assertRedirect();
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
        $this->assertSame([8000, 12000, 10], [$item->promo_price, $item->original_price, $item->quota]);

        // Produk yang sama dua kali di Flash Sale yang sama
        $this->post(route('flash-sales.items.store', $sale), $this->itemBody())->assertSessionHasErrors('vip_service_id');
        // Harga coret harus di atas promo
        $this->post(route('flash-sales.items.store', $sale), $this->itemBody(['vip_service_id' => 3, 'original_price' => 8000]))->assertSessionHasErrors('original_price');
        // Promo tidak lebih murah dari harga jual saat ini (11.000) tidak akan pernah berlaku: ditolak
        $this->put(route('flash-sales.items.update', [$sale, $item]), $this->itemBody(['promo_price' => 11000, 'original_price' => 15000]))->assertSessionHasErrors('promo_price');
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

        $this->post(route('flash-sales.items.store', $sale), $this->itemBody(['vip_service_id' => 2, 'promo_price' => 1000, 'original_price' => 2000]))
            ->assertSessionHasErrors('vip_service_id');
        $this->post(route('flash-sales.items.store', $sale), $this->itemBody(['vip_service_id' => 3, 'promo_price' => 1500, 'original_price' => 2500]))
            ->assertSessionHasErrors('vip_service_id');

        $this->assertSame(0, FlashSaleItem::count());
    }

    public function test_item_actions_cannot_cross_flash_sales(): void
    {
        $this->actingAs($this->user(self::FULL));
        $a = $this->sale();
        $b = $this->sale();
        $item = FlashSaleItem::create(['flash_sale_id' => $a->id, 'vip_service_id' => 1, 'promo_price' => 8000, 'original_price' => 12000, 'quota' => 5]);

        $this->put(route('flash-sales.items.update', [$b, $item]), $this->itemBody(['promo_price' => 100]))->assertNotFound();
        $this->delete(route('flash-sales.items.destroy', [$b, $item]))->assertNotFound();
        $this->assertSame(8000, $item->fresh()->promo_price);
    }

    public function test_item_mass_assignment_cannot_move_or_retarget_an_item(): void
    {
        $this->actingAs($this->user(self::FULL));
        $a = $this->sale();
        $b = $this->sale();
        $item = FlashSaleItem::create(['flash_sale_id' => $a->id, 'vip_service_id' => 1, 'promo_price' => 8000, 'original_price' => 12000, 'quota' => 5]);

        $this->put(route('flash-sales.items.update', [$a, $item]), $this->itemBody(['flash_sale_id' => $b->id, 'vip_service_id' => 2, 'id' => 99]));

        $item->refresh();
        $this->assertSame($a->id, $item->flash_sale_id);
        $this->assertSame(1, $item->vip_service_id);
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
}
