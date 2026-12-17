<?php

namespace Tests\Feature;

use App\Models\ManualTransferAccount;
use App\Models\PaymentSetting;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ProductStockAndFulfillmentLockTest extends TestCase
{
    use RefreshDatabase;

    private ServiceCategory $category;

    private ManualTransferAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Mail::fake();
        Http::fake();

        config([
            'digiflazz.mode' => 'development',
            'digiflazz.fulfillment_enabled' => false,
            'digiflazz.allow_production_transactions' => false,
            'vipayment.enabled' => false,
        ]);

        $this->category = ServiceCategory::create([
            'kind' => 'game',
            'name' => 'Mobile Legends',
            'slug' => 'ml-stock-test',
            'label' => 'Mobile Legends',
            'input_type' => 'game_id_zone',
            'is_active' => true,
        ]);

        $this->account = ManualTransferAccount::create([
            'bank_name' => 'BCA',
            'account_number' => '1234567890',
            'account_holder' => 'PT FAVOR',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        PaymentSetting::current()->update(['va_cstore_active' => true, 'qris_active' => true]);
    }

    private function makeService(array $over = []): VipService
    {
        return VipService::create(array_merge([
            'service_category_id' => $this->category->id,
            'kind' => 'game',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'code' => 'ML86',
            'name' => '86 Diamonds',
            'category' => 'Mobile Legends',
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
            'stock' => 0,
            'price_basic' => 18000,
            'price_premium' => 18000,
            'price_special' => 18000,
            'margin_type' => 'fixed',
            'margin_value' => 2000,
            'sell_price' => 20000,
        ], $over));
    }

    private function checkoutPayload(VipService $service): array
    {
        return [
            'service_id' => $service->id,
            'target' => '12345678',
            'zone' => '1234',
            'name' => 'Budi Santoso',
            'email' => 'budi@gmail.com',
            'phone' => '081374928154',
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel' => 'manual_transfer',
            'manual_transfer_account_id' => $this->account->id,
        ];
    }

    public function test_available_unlimited_product_with_fulfillment_off_is_order_locked_not_out_of_stock(): void
    {
        config(['digiflazz.fulfillment_enabled' => false]);
        $service = $this->makeService();

        $this->assertFalse($service->is_out_of_stock);
        $this->assertTrue($service->is_order_locked);
        $this->assertFalse($service->is_orderable);
        $this->assertSame('Stok: unlimited', $service->stock_label);

        $res = $this->get(route('storefront.product', $this->category->slug));
        $res->assertOk();

        $detail = $res->viewData('detail');
        $items = collect($detail['categories'])->flatMap(fn ($g) => $g['items'])->values();
        $this->assertCount(1, $items);
        $this->assertFalse($items[0]['outOfStock']);
        $this->assertTrue($items[0]['orderLocked']);
        $this->assertFalse($items[0]['soldOut']);
        $this->assertSame('order_locked', $items[0]['status']);

        // SEO JSON-LD tetap merender harga karena stok produk tersedia.
        $expectedPrice = (string) (int) $service->fresh()->sell_price;
        $res->assertSee('"@type":"AggregateOffer"', false);
        $res->assertSee('"lowPrice":"'.$expectedPrice.'"', false);

        // Tombol checkout awal harus disabled (belum memilih nominal & belum melengkapi data).
        $res->assertSee('data-role="pp-order-button" disabled aria-disabled="true" data-checkout-ready="false"', false);

        // Frontend script tidak menampilkan "Habis" maupun "Segera Dibuka" saat orderLocked,
        // hanya memblokir pemilihan saat outOfStock, merender badge Pengiriman INSTAN untuk item tersedia,
        // dan menyinkronkan status checkoutReady.
        $js = (string) file_get_contents(public_path('assets/js/purchase-panel.js'));
        $normalizedJs = str_replace("\r\n", "\n", $js);
        $this->assertStringNotContainsString('Segera Dibuka', $js);
        $this->assertStringNotContainsString('pp-nominal-btn__locked', $js);
        $this->assertStringContainsString('pp-nominal-btn__soldout">Habis</span>', $js);
        $this->assertStringContainsString("(outOfStock\n              ? '<span class=\"pp-nominal-btn__soldout\">Habis</span>'\n              : lowStock(item)\n              ? '<span class=\"pp-nominal-btn__stock\">Sisa ' + formatIDR(item.stock) + '</span>'\n              : '<span class=\"pp-nominal-btn__instant\">", $normalizedJs);
        $this->assertStringContainsString('/assets/images/icons/lightning.gif', $js);
        $this->assertStringContainsString('if (!found || isOutOfStock(found)) return;', $js);
        $this->assertStringContainsString("(outOfStock ? ' disabled aria-disabled=\"true\"' : '')", $js);
        $this->assertStringContainsString('function isCheckoutReady()', $js);
        $this->assertStringContainsString('function syncCheckoutButton()', $js);

        // Checkout wajib tetap ditolak HTTP 422 tanpa membuat order dan tanpa request provider.
        $checkout = $this->postJson('/checkout', $this->checkoutPayload($service));
        $checkout->assertStatus(422);
        $checkout->assertJsonValidationErrors('service_id');
        $this->assertStringContainsString('belum dibuka', (string) $checkout->json('errors.service_id.0'));
        $this->assertSame(0, VipTransaction::count());
        Http::assertNothingSent();
    }

    public function test_empty_product_is_out_of_stock_and_rejected_as_habis(): void
    {
        config(['digiflazz.fulfillment_enabled' => true]);
        $service = $this->makeService(['code' => 'ML-EMPTY', 'status' => 'empty']);

        $this->assertTrue($service->is_out_of_stock);
        $this->assertFalse($service->is_order_locked);
        $this->assertFalse($service->is_orderable);

        $res = $this->get(route('storefront.product', $this->category->slug));
        $res->assertOk();

        $detail = $res->viewData('detail');
        $items = collect($detail['categories'])->flatMap(fn ($g) => $g['items'])->values();
        $this->assertTrue($items[0]['outOfStock']);
        $this->assertFalse($items[0]['orderLocked']);
        $this->assertTrue($items[0]['soldOut']);
        $this->assertSame('out_of_stock', $items[0]['status']);
        $res->assertDontSee('"@type":"AggregateOffer"', false);

        $checkout = $this->postJson('/checkout', $this->checkoutPayload($service));
        $checkout->assertStatus(422);
        $checkout->assertJsonValidationErrors('service_id');
        $this->assertStringContainsString('habis', mb_strtolower((string) $checkout->json('errors.service_id.0')));
        $this->assertSame(0, VipTransaction::count());
        Http::assertNothingSent();
    }

    public function test_available_product_with_fulfillment_on_is_selectable_and_can_checkout(): void
    {
        config(['digiflazz.fulfillment_enabled' => true]);
        $service = $this->makeService(['code' => 'ML-OPEN']);

        $this->assertFalse($service->is_out_of_stock);
        $this->assertFalse($service->is_order_locked);
        $this->assertTrue($service->is_orderable);

        $res = $this->get(route('storefront.product', $this->category->slug));
        $res->assertOk();

        $detail = $res->viewData('detail');
        $items = collect($detail['categories'])->flatMap(fn ($g) => $g['items'])->values();
        $this->assertFalse($items[0]['outOfStock']);
        $this->assertFalse($items[0]['orderLocked']);
        $this->assertSame('available', $items[0]['status']);

        $checkout = $this->postJson('/checkout', $this->checkoutPayload($service));
        $checkout->assertCreated();
        $this->assertSame(1, VipTransaction::count());
        Http::assertNothingSent();
    }

    public function test_limited_stock_product_follows_actual_stock_quantity_and_preserves_admin_label(): void
    {
        config(['digiflazz.fulfillment_enabled' => true]);
        $inStock = $this->makeService([
            'code' => 'ML-LIM-5',
            'name' => 'Limited 5',
            'unlimited_stock' => false,
            'stock' => 5,
        ]);
        $zeroStock = $this->makeService([
            'code' => 'ML-LIM-0',
            'name' => 'Limited 0',
            'unlimited_stock' => false,
            'stock' => 0,
        ]);

        $this->assertFalse($inStock->is_out_of_stock);
        $this->assertTrue($inStock->is_orderable);
        $this->assertSame('Stok: 5', $inStock->stock_label);

        $this->assertTrue($zeroStock->is_out_of_stock);
        $this->assertFalse($zeroStock->is_orderable);
        $this->assertSame('Stok: 0', $zeroStock->stock_label);

        $res = $this->get(route('storefront.product', $this->category->slug));
        $res->assertOk();

        $items = collect($res->viewData('detail')['categories'])
            ->flatMap(fn ($g) => $g['items'])
            ->keyBy('id');

        $this->assertFalse($items[$inStock->id]['outOfStock']);
        $this->assertSame(5, $items[$inStock->id]['stock']);
        $this->assertSame('available', $items[$inStock->id]['status']);

        $this->assertTrue($items[$zeroStock->id]['outOfStock']);
        $this->assertSame(0, $items[$zeroStock->id]['stock']);
        $this->assertSame('out_of_stock', $items[$zeroStock->id]['status']);

        $checkoutZero = $this->postJson('/checkout', $this->checkoutPayload($zeroStock));
        $checkoutZero->assertStatus(422);
        $this->assertStringContainsString('habis', mb_strtolower((string) $checkoutZero->json('errors.service_id.0')));
        $this->assertSame(0, VipTransaction::count());
        Http::assertNothingSent();
    }
}
