<?php

namespace Tests\Feature;

use App\Models\CatalogFilter;
use App\Models\Customer;
use App\Models\ManualTransferAccount;
use App\Models\PaymentSetting;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DashboardUserTopUpFlowTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private CatalogFilter $filter;

    private ServiceCategory $category;

    private VipService $service;

    private ManualTransferAccount $bank;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        config(['digiflazz.fulfillment_enabled' => true]);

        $this->customer = Customer::create([
            'name' => 'Budi Santoso',
            'username' => 'budisantoso',
            'email' => 'budi@example.com',
            'phone' => '081234567890',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
        ]);
        $this->customer->forceFill(['email_verified_at' => now()])->save();

        $this->filter = CatalogFilter::create([
            'key' => 'game',
            'label' => 'Game',
            'is_active' => true,
            'is_fallback' => false,
            'sort_order' => 1,
        ]);

        $this->category = ServiceCategory::create([
            'catalog_filter_id' => $this->filter->id,
            'kind' => 'game',
            'name' => 'MOBILE LEGENDS',
            'label' => 'Mobile Legends',
            'slug' => 'mobile-legends-dash-flow',
            'input_type' => 'game_id_zone',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->service = VipService::create([
            'service_category_id' => $this->category->id,
            'kind' => 'game',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'code' => 'ML-DASH-86',
            'name' => 'Mobile Legends 86 Diamonds',
            'category' => 'MOBILE LEGENDS',
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
            'stock' => 0,
            'price_basic' => 18000,
            'price_premium' => 18000,
            'price_special' => 18000,
            'margin_type' => 'flat',
            'margin_value' => 2000,
            'sell_price' => 20000,
            'meta' => ['region_group' => 'INDONESIA'],
        ]);

        $this->bank = ManualTransferAccount::create([
            'bank_code' => 'bca',
            'bank_name' => 'BCA',
            'account_number' => '1234567890',
            'account_holder' => 'PT FAVOR DIGITAL',
            'is_active' => true,
            'priority' => 1,
        ]);

        PaymentSetting::current()->update([
            'manual_transfer_active' => true,
            'qris_manual_active' => false,
        ]);
    }

    public function test_authenticated_customer_can_complete_top_up_from_dashboard_to_invoice_and_history(): void
    {
        // 1. Dashboard utama adalah Account Center (tanpa tombol Order / Top Up)
        $this->actingAs($this->customer, 'customer')
            ->get(route('storefront.dashboard.index'))
            ->assertOk()
            ->assertDontSee('Order / Top Up');

        // 2. /dashboard/order & /dashboard/order/{filterKey}/{slug} diarahkan aman ke storefront publik
        $this->actingAs($this->customer, 'customer')
            ->get(route('storefront.dashboard.order'))
            ->assertRedirect(route('storefront.home'));

        $this->actingAs($this->customer, 'customer')
            ->get(route('storefront.dashboard.order.product', [
                'filterKey' => $this->filter->key,
                'slug' => $this->category->slug,
            ]))
            ->assertRedirect(route('storefront.product', ['category' => $this->category->slug]));

        // 3. Halaman produk di storefront publik memuat nominal & endpoint checkout untuk pelanggan login
        $this->actingAs($this->customer, 'customer')
            ->get(route('storefront.product', ['category' => $this->category->slug]))
            ->assertOk()
            ->assertSee($this->category->label)
            ->assertSee('86 Diamonds')
            ->assertSee(route('storefront.checkout'), false);

        // 5. Pratinjau harga & kode unik melalui /checkout/quote
        $quoteRes = $this->actingAs($this->customer, 'customer')
            ->postJson(route('storefront.checkout-quote'), [
                'service_id' => $this->service->id,
                'quantity' => 1,
                'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
                'payment_channel' => 'manual',
                'manual_transfer_account_id' => $this->bank->id,
            ]);

        $quoteRes->assertOk()
            ->assertJsonStructure([
                'product_price',
                'admin_fee',
                'unique_code',
                'total_amount',
            ]);

        $expectedTotal = (int) $quoteRes->json('total_amount');

        // 6. Checkout melalui POST /checkout (backend yang sama, tanpa duplikasi sistem)
        $checkoutRes = $this->actingAs($this->customer, 'customer')
            ->postJson(route('storefront.checkout'), [
                'service_id' => $this->service->id,
                'target' => '123456789',
                'zone' => '1234',
                'quantity' => 1,
                'name' => $this->customer->name,
                'email' => $this->customer->email,
                'phone' => $this->customer->phone,
                'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
                'payment_channel' => 'manual',
                'manual_transfer_account_id' => $this->bank->id,
                'idempotency_key' => 'dash_topup_flow_0001',
            ]);

        $checkoutRes->assertCreated();

        $reference = (string) $checkoutRes->json('data.reference');
        $this->assertNotSame('', $reference);

        $trx = VipTransaction::where('reference', $reference)->firstOrFail();
        $this->assertSame($this->customer->id, $trx->customer_id);
        $this->assertSame('123456789', $trx->target);
        $this->assertSame('1234', $trx->zone);
        $this->assertSame($expectedTotal, (int) $trx->payment_amount);

        // 7. Halaman pembayaran / invoice dapat dibuka dan menampilkan status pembayaran
        $this->actingAs($this->customer, 'customer')
            ->get(route('storefront.payment.show', $reference))
            ->assertOk()
            ->assertSee($reference)
            ->assertSee($this->service->name);

        // 8. Transaksi muncul di dashboard utama dan riwayat transaksi pelanggan
        $this->actingAs($this->customer, 'customer')
            ->get(route('storefront.dashboard.index'))
            ->assertOk()
            ->assertSee($reference);

        $this->actingAs($this->customer, 'customer')
            ->get(route('storefront.dashboard.history'))
            ->assertOk()
            ->assertSee($reference)
            ->assertSee('123456789');
    }

    public function test_dashboard_routes_enforce_customer_auth_and_transaction_isolation(): void
    {
        // Guest dialihkan ke halaman login pelanggan (/masuk), bukan login admin
        $this->get(route('storefront.dashboard.index'))->assertRedirect(route('storefront.login'));
        $this->get(route('storefront.dashboard.order'))->assertRedirect(route('storefront.login'));
        $this->get(route('storefront.dashboard.history'))->assertRedirect(route('storefront.login'));
        $this->get(route('storefront.dashboard.report'))->assertRedirect(route('storefront.login'));
        $this->get(route('storefront.dashboard.profile'))->assertRedirect(route('storefront.login'));

        $trxA = VipTransaction::create([
            'reference' => 'FAV-ISOLATION-AAA',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'kind' => 'game',
            'vip_service_id' => $this->service->id,
            'service_code' => $this->service->code,
            'service_name' => $this->service->name,
            'target' => '999888777',
            'zone' => '4321',
            'quantity' => 1,
            'cost_price' => 18000,
            'sell_price' => 20000,
            'payment_amount' => 20123,
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'manual_transfer_account_id' => $this->bank->id,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_SUCCESS,
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->name,
            'customer_email' => $this->customer->email,
            'customer_phone' => $this->customer->phone,
        ]);

        $otherCustomer = Customer::create([
            'name' => 'Pengguna Lain',
            'username' => 'penggunalain',
            'email' => 'lain@example.com',
            'phone' => '081299998888',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
        ]);
        $otherCustomer->forceFill(['email_verified_at' => now()])->save();

        // Pelanggan lain tidak boleh melihat transaksi milik Budi
        $this->actingAs($otherCustomer, 'customer')
            ->get(route('storefront.dashboard.index'))
            ->assertOk()
            ->assertDontSee($trxA->reference);

        $this->actingAs($otherCustomer, 'customer')
            ->get(route('storefront.dashboard.history'))
            ->assertOk()
            ->assertDontSee($trxA->reference);

        $this->actingAs($otherCustomer, 'customer')
            ->get(route('storefront.dashboard.report'))
            ->assertOk()
            ->assertSee('Belum ada transaksi pada periode');
    }
}
