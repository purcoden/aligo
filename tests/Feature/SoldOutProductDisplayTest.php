<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\VipService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;
use App\Services\Vipayment\OrderService;
use App\Http\Controllers\Store\StorefrontController;
use RuntimeException;
use Tests\TestCase;

/**
 * Produk empty yang is_active=1 tetap tampil ("Habis") tetapi tidak bisa dipesan.
 */
class SoldOutProductDisplayTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['digiflazz.fulfillment_enabled' => true]);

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
            'provider' => 'digiflazz', 'kind' => 'game', 'service_category_id' => $catId, 'code' => 'S' . uniqid(),
            'name' => 'SKU', 'meta' => ['joki' => false],
            'status' => 'available', 'is_active' => true, 'sell_price' => 1000,
        ], $attrs));
    }

    public function test_listable_includes_active_empty_but_sellable_does_not(): void
    {
        $cat = $this->category(1);
        $this->service(1, ['name' => 'ok']);
        $this->service(1, ['name' => 'habis', 'status' => 'empty']);
        $this->service(1, ['name' => 'mati', 'status' => 'empty', 'is_active' => false]);
        $this->service(1, ['name' => 'joki', 'status' => 'empty', 'meta' => ['joki' => true]]);

        $this->assertEqualsCanonicalizing(['ok', 'habis'], $cat->services()->listable()->pluck('name')->all());
        $this->assertSame(['ok'], $cat->services()->sellable()->pluck('name')->all());
    }

    public function test_category_with_only_active_empty_product_still_listed_but_inactive_one_is_not(): void
    {
        $this->category(1);
        $this->service(1, ['status' => 'empty']);
        $this->category(2);
        $this->service(2, ['status' => 'empty', 'is_active' => false]);

        $ids = ServiceCategory::query()->storefront()->pluck('id')->all();

        $this->assertContains(1, $ids);
        $this->assertNotContains(2, $ids);
    }

    public function test_nominal_item_marks_empty_sold_out_and_never_instant(): void
    {
        $this->category(1);
        $ok    = $this->service(1, ['name' => 'Tersedia 10']);
        $empty = $this->service(1, ['name' => 'Habis 20', 'status' => 'empty']);

        $controller = app(StorefrontController::class);
        $method     = new \ReflectionMethod($controller, 'nominalItem');

        $okItem    = $method->invoke($controller, $ok, false, false, null, true);
        $emptyItem = $method->invoke($controller, $empty, false, false, null, true);

        $this->assertFalse($okItem['soldOut']);
        $this->assertTrue($okItem['instant']);
        $this->assertTrue($emptyItem['soldOut']);
        $this->assertFalse($emptyItem['instant'], 'produk habis tidak boleh Pengiriman Instan');
    }

    public function test_order_service_rejects_empty_product_in_draft_and_place(): void
    {
        $service = $this->service(1, ['status' => 'empty']);
        $orders  = app(OrderService::class);

        foreach ([
            fn() => $orders->draft($service, ['target' => '123']),
            fn() => $orders->place($service, ['target' => '123']),
        ] as $call) {
            try {
                $call();
                $this->fail('Pesanan produk habis seharusnya ditolak.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('Produk ini sedang kosong.', $e->getMessage());
                // Pesan sampai ke pelanggan: kode layanan hanya boleh ada di log.
                $this->assertStringNotContainsString($service->code, $e->getMessage());
                $this->assertSame(\App\Support\SafeMessage::UNAVAILABLE, \App\Support\SafeMessage::forCustomer($e, 'fallback'));
            }
        }
    }

    public function test_deactivate_empty_on_sync_is_off_by_default(): void
    {
        $this->assertFalse((bool) config('vipayment.deactivate_empty_on_sync'));
    }
}
