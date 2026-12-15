<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\VipService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Aligo BELUM membuka joki maupun topup-via-login untuk dijual.
 *   - SKU joki (meta.joki = true) tidak pernah ikut scopeSellable.
 *   - Kategori di config('vipayment.not_sellable') tidak muncul di storefront.
 * Skema tabel dibangun manual di :memory: (seed dari database/aligo.sql).
 */
class StorefrontSellabilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('vip_services');
        Schema::dropIfExists('service_categories');

        Schema::create('service_categories', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16)->default('game');
            $table->string('name', 120);
            $table->string('label', 120)->nullable();
            $table->text('server_options')->nullable();
            $table->string('input_type', 64)->nullable();
            $table->string('slug', 190)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('vip_services', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 24)->default('digiflazz');
            $table->string('kind', 16)->default('game');
            $table->unsignedBigInteger('service_category_id')->nullable();
            $table->string('code', 64);
            $table->string('category', 120)->default('-');
            $table->string('name', 255);
            $table->text('note')->nullable();
            $table->string('server', 32)->nullable();
            $table->longText('meta')->nullable();
            $table->string('input_type', 64)->nullable();
            $table->integer('price_basic')->default(0);
            $table->integer('price_premium')->default(0);
            $table->integer('price_special')->default(0);
            $table->integer('sell_price')->default(0);
            $table->string('status', 16)->default('available');
            $table->boolean('is_active')->default(true);
            $table->string('margin_type', 8)->default('flat');
            $table->decimal('margin_value', 12, 2)->default(0);
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('vip_services');
        Schema::dropIfExists('service_categories');
        parent::tearDown();
    }

    private function category(int $id, array $attrs = []): ServiceCategory
    {
        return ServiceCategory::query()->forceCreate(array_merge([
            'id' => $id, 'kind' => 'game', 'name' => "Cat {$id}", 'label' => "Cat {$id}",
            'slug' => "cat-{$id}", 'is_active' => true,
        ], $attrs));
    }

    private function service(int $catId, array $attrs = []): VipService
    {
        return VipService::query()->forceCreate(array_merge([
            'kind' => 'game', 'service_category_id' => $catId, 'code' => 'S' . uniqid(),
            'name' => 'SKU', 'meta' => ['joki' => false],
            'status' => 'available', 'is_active' => true, 'sell_price' => 1000,
        ], $attrs));
    }

    public function test_joki_skus_are_never_sellable(): void
    {
        config(['digiflazz.fulfillment_enabled' => true]);
        $cat = $this->category(1, ['name' => 'Mobile Legends']);
        $this->service(1, ['name' => 'diamonds', 'meta' => ['joki' => false]]);
        $this->service(1, ['name' => 'joki mythic', 'meta' => ['joki' => true]]);
        $this->service(1, ['name' => 'no meta key', 'meta' => ['min' => 1]]);

        $sellable = $cat->services()->sellable()->pluck('name')->all();

        $this->assertContains('diamonds', $sellable);
        $this->assertContains('no meta key', $sellable);
        $this->assertNotContains('joki mythic', $sellable);
    }

    public function test_not_sellable_categories_are_hidden_from_storefront(): void
    {
        Config::set('vipayment.not_sellable', [777]);

        $blocked = $this->category(777, ['name' => 'Roblox Via Login']);
        $this->service(777, ['name' => 'via login sku']);

        $ok = $this->category(778, ['name' => 'Normal Game']);
        $this->service(778, ['name' => 'diamonds']);

        $ids = ServiceCategory::query()->storefront()->pluck('id')->all();

        $this->assertNotContains(777, $ids, 'kategori not_sellable tidak boleh muncul');
        $this->assertContains(778, $ids);
    }

    public function test_not_sellable_product_page_returns_404(): void
    {
        Config::set('vipayment.not_sellable', [779]);
        $this->category(779, ['name' => 'eFootball Vilog', 'slug' => 'game-efootball-vilog']);
        $this->service(779);

        // route model binding pakai slug; controller mem-block dengan 404.
        $this->get('/produk/game-efootball-vilog')->assertNotFound();
    }

    /**
     * Kategori "Vilog" (via-login) baru dari sync — mis. hasil pemisahan
     * "Mobile Legends Vilog" — harus otomatis tersembunyi dari storefront
     * WALAU id-nya belum sempat ditambahkan ke config('vipayment.not_sellable').
     */
    public function test_vilog_named_categories_are_hidden_without_explicit_config(): void
    {
        Config::set('vipayment.not_sellable', []);

        $blocked = $this->category(801, ['name' => 'Mobile Legends Vilog']);
        $this->service(801, ['name' => 'via login sku']);

        $ok = $this->category(802, ['name' => 'Mobile Legends A']);
        $this->service(802, ['name' => 'diamonds']);

        $ids = ServiceCategory::query()->storefront()->pluck('id')->all();

        $this->assertNotContains(801, $ids, 'kategori "Vilog" tidak boleh muncul walau tidak ada di not_sellable');
        $this->assertContains(802, $ids);
    }

    public function test_vilog_named_product_page_returns_404_without_explicit_config(): void
    {
        Config::set('vipayment.not_sellable', []);
        $this->category(803, ['name' => 'Mobile Legends Vilog', 'slug' => 'mobile-legends-vilog']);
        $this->service(803);

        $this->get('/produk/mobile-legends-vilog')->assertNotFound();
    }
}
