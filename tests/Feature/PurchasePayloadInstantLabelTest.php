<?php

namespace Tests\Feature;

use App\Http\Controllers\Store\StorefrontController;
use App\Models\CatalogFilter;
use App\Models\ServiceCategory;
use App\Models\VipService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsFlashSaleSchema;
use Tests\TestCase;

/**
 * Kontrak label "Pengiriman Instan" di purchasePayload()/nominalItem():
 * game/prepaid/voucher/streaming mendapat 'instant' => true; sosial media,
 * via-login, joki, dan item habis TIDAK PERNAH mendapat 'instant' => true.
 * Presentation-only — tidak menyentuh checkout/payment/fulfillment. Lihat
 * App\Support\ServiceLabel::showsInstantLabel() dan
 * App\Services\Fulfillment\FulfillmentMapping::resolve() (guard joki/via-login
 * yang sama dipakai di sini, bukan sistem klasifikasi baru).
 */
class PurchasePayloadInstantLabelTest extends TestCase
{
    use BuildsFlashSaleSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildFlashSaleSchema();

        Schema::dropIfExists('payment_settings');
        Schema::create('payment_settings', fn(Blueprint $table) => $table->id());

        Schema::dropIfExists('manual_transfer_accounts');
        Schema::create('manual_transfer_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('priority')->default(1);
            $table->boolean('is_active')->default(true);
        });

        Schema::dropIfExists('catalog_filters');
        Schema::create('catalog_filters', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('label', 120);
            $table->unsignedInteger('sort_order')->default(1);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        CatalogFilter::forgetFallbackLabelCache();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('payment_settings');
        Schema::dropIfExists('manual_transfer_accounts');
        Schema::dropIfExists('catalog_filters');
        CatalogFilter::forgetFallbackLabelCache();
        parent::tearDown();
    }

    private function payload(ServiceCategory $category, VipService ...$services): array
    {
        $method = new \ReflectionMethod(StorefrontController::class, 'purchasePayload');
        $method->setAccessible(true);

        return $method->invoke(app(StorefrontController::class), $category, new Collection($services));
    }

    private function category(int $id, string $kind = 'game'): ServiceCategory
    {
        $c = new ServiceCategory(['kind' => $kind, 'label' => 'Test', 'slug' => 'test-cat-' . $id]);
        $c->id = $id;
        $c->setRelation('catalogFilter', null);

        return $c;
    }

    private function service(int $categoryId, array $attrs = []): VipService
    {
        $s = new VipService(array_merge([
            'kind' => 'game', 'code' => 'X1', 'category' => 'Test', 'name' => '100 Diamonds',
            'price_basic' => 1000, 'sell_price' => 1100, 'status' => 'available', 'is_active' => true,
            'margin_type' => 'flat', 'margin_value' => 0,
        ], $attrs));
        $s->service_category_id = $categoryId;

        return $s;
    }

    private function firstItem(array $payload): array
    {
        return $payload['categories'][0]['items'][0];
    }

    /** @dataProvider instantKindProvider */
    public function test_game_prepaid_kinds_yield_instant_item(string $kind): void
    {
        $category = $this->category(910001, $kind);
        $payload  = $this->payload($category, $this->service(910001, ['kind' => $kind]));
        $item     = $this->firstItem($payload);

        $this->assertTrue($item['instant'], $kind);
        $this->assertNotSame('', $payload['instantIconHtml']);
    }

    public static function instantKindProvider(): array
    {
        return [
            'game' => ['game'],
            'prepaid' => ['prepaid'],
        ];
    }

    public function test_social_media_item_is_never_instant(): void
    {
        $category = $this->category(910002, 'social');
        $payload  = $this->payload($category, $this->service(910002, ['kind' => 'social']));

        $this->assertFalse($this->firstItem($payload)['instant']);
    }

    public function test_sold_out_item_is_never_instant(): void
    {
        $category = $this->category(910004);
        $payload  = $this->payload($category, $this->service(910004, ['status' => 'empty']));

        $this->assertTrue($this->firstItem($payload)['soldOut']);
        $this->assertFalse($this->firstItem($payload)['instant']);
    }

    public function test_joki_item_is_never_instant(): void
    {
        $category = $this->category(910005);
        $payload  = $this->payload($category, $this->service(910005, ['meta' => ['joki' => true]]));

        $this->assertFalse($this->firstItem($payload)['instant']);
    }

    public function test_via_login_sku_is_never_instant(): void
    {
        $category = $this->category(910007);
        $payload  = $this->payload($category, $this->service(910007, ['code' => 'FFVILOG10']));

        $this->assertFalse($this->firstItem($payload)['instant']);
    }

    public function test_instant_label_can_be_disabled_globally(): void
    {
        config(['storefront.instant_label.enabled' => false]);

        $category = $this->category(910006);
        $payload  = $this->payload($category, $this->service(910006));

        $this->assertFalse($this->firstItem($payload)['instant']);
    }
}
