<?php

namespace Tests\Feature;

use App\Http\Controllers\Store\StorefrontController;
use App\Models\CatalogFilter;
use App\Models\Customer;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DashboardOrderCatalogCollectionTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private CatalogFilter $filter;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = Customer::create([
            'name' => 'Pelanggan Uji',
            'username' => 'pelangganuji',
            'email' => 'pelanggan@example.com',
            'phone' => '081234567890',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->filter = CatalogFilter::create([
            'key' => 'game-test',
            'label' => 'Game Test',
            'is_active' => true,
            'is_fallback' => false,
            'sort_order' => 1,
        ]);
    }

    /**
     * @return array{category: ServiceCategory, service: VipService}
     */
    private function createSellableCategory(int $index, ?string $name = null): array
    {
        $categoryName = $name ?? "TEST GAME {$index}";

        $category = ServiceCategory::create([
            'catalog_filter_id' => $this->filter->id,
            'kind' => 'game',
            'name' => $categoryName,
            'label' => $categoryName,
            'slug' => "test-game-{$index}",
            'input_type' => 'game_id_zone',
            'is_active' => true,
            'sort_order' => $index,
        ]);

        $service = VipService::create([
            'service_category_id' => $category->id,
            'kind' => 'game',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'code' => "TG-{$index}-100",
            'name' => "{$categoryName} 100 Diamonds",
            'category' => $categoryName,
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
            'stock' => 0,
            'price_basic' => 10000,
            'price_premium' => 10000,
            'price_special' => 10000,
            'margin_type' => 'percent',
            'margin_value' => 10,
            'sell_price' => 11000,
        ]);

        return ['category' => $category, 'service' => $service];
    }

    private function recordSuccessSale(VipService $service, int $index): void
    {
        VipTransaction::create([
            'reference' => "FAV-POP-{$index}-".strtoupper(substr(md5((string) $index), 0, 6)),
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'kind' => 'game',
            'vip_service_id' => $service->id,
            'service_code' => $service->code,
            'service_name' => $service->name,
            'target' => '123456789',
            'zone' => '1234',
            'quantity' => 1,
            'cost_price' => 10000,
            'sell_price' => 11000,
            'payment_amount' => 11000,
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_SUCCESS,
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->name,
            'customer_email' => $this->customer->email,
            'customer_phone' => $this->customer->phone,
        ]);
    }

    public function test_dashboard_order_catalog_handles_empty_support_collection_when_under_popular_threshold(): void
    {
        $created = $this->createSellableCategory(1);

        $response = $this->actingAs($this->customer, 'customer')
            ->get(route('storefront.dashboard.order.catalog', ['filterKey' => $this->filter->key]));

        $response->assertOk()
            ->assertViewIs('store.dashboard.order.catalog')
            ->assertViewHas('popularIsReal', false)
            ->assertSee($created['category']->label)
            ->assertSee('Pilih produk');
    }

    public function test_dashboard_order_catalog_handles_reset_to_support_collection_when_popular_items_below_minimum(): void
    {
        config(['storefront.featured_categories' => []]);

        for ($i = 1; $i <= 12; $i++) {
            $this->createSellableCategory($i);
        }

        $response = $this->actingAs($this->customer, 'customer')
            ->get(route('storefront.dashboard.order.catalog', ['filterKey' => $this->filter->key]));

        $response->assertOk()
            ->assertViewIs('store.dashboard.order.catalog')
            ->assertViewHas('popularIsReal', false)
            ->assertSee('Pilih produk');
    }

    public function test_dashboard_order_catalog_renders_real_popular_section_when_sales_exist(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $item = $this->createSellableCategory($i);

            if ($i <= 3) {
                $this->recordSuccessSale($item['service'], $i);
            }
        }

        $response = $this->actingAs($this->customer, 'customer')
            ->get(route('storefront.dashboard.order.catalog', ['filterKey' => $this->filter->key]));

        $response->assertOk()
            ->assertViewIs('store.dashboard.order.catalog')
            ->assertViewHas('popularIsReal', true)
            ->assertSee('Populer')
            ->assertSee('Semua produk');
    }

    public function test_dashboard_and_storefront_related_pages_work_without_regression(): void
    {
        $created = $this->createSellableCategory(1);

        $this->actingAs($this->customer, 'customer')
            ->get(route('storefront.dashboard.index'))
            ->assertOk();

        $this->actingAs($this->customer, 'customer')
            ->get(route('storefront.dashboard.order'))
            ->assertRedirect(route('storefront.dashboard.order.catalog', ['filterKey' => $this->filter->key]));

        $this->actingAs($this->customer, 'customer')
            ->get(route('storefront.dashboard.order.product', [
                'filterKey' => $this->filter->key,
                'category' => $created['category']->slug,
            ]))
            ->assertOk()
            ->assertSee($created['category']->label);

        $this->get('/')->assertOk();
    }

    public function test_popular_is_real_accepts_both_support_and_eloquent_collections(): void
    {
        $controller = new class extends StorefrontController
        {
            public function checkPopularIsReal(SupportCollection $popular): bool
            {
                return $this->popularIsReal($popular);
            }
        };

        $noSales = new ServiceCategory(['name' => 'A']);
        $noSales->setAttribute('sales_count', 0);

        $withSales = new ServiceCategory(['name' => 'B']);
        $withSales->setAttribute('sales_count', 5);

        $this->assertFalse($controller->checkPopularIsReal(collect()));
        $this->assertFalse($controller->checkPopularIsReal(collect([$noSales])));
        $this->assertTrue($controller->checkPopularIsReal(collect([$noSales, $withSales])));
        $this->assertFalse($controller->checkPopularIsReal(new EloquentCollection([$noSales])));
        $this->assertTrue($controller->checkPopularIsReal(new EloquentCollection([$noSales, $withSales])));
    }
}
