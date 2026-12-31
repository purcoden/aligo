<?php

namespace Tests\Feature;

use App\Models\ManualTransferAccount;
use App\Models\Module;
use App\Models\PaymentSetting;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\ServiceCategory;
use App\Models\ServicePriceHistory;
use App\Models\User;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Digiflazz\CustomerNoFormatter;
use App\Services\Digiflazz\DigiflazzFulfillmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProductionReadinessHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_trusted_proxies_config_is_resolved_and_never_wildcard(): void
    {
        $resolved = config('trustedproxies.resolved');

        $this->assertIsArray($resolved);
        $this->assertNotEmpty($resolved);
        $this->assertContains('127.0.0.0/8', $resolved);
        $this->assertNotContains('*', $resolved);
        $this->assertNotContains('**', $resolved);
    }

    public function test_not_sellable_uses_name_patterns_instead_of_hardcoded_ids(): void
    {
        $this->assertSame([], config('vipayment.not_sellable'));

        $valid = ServiceCategory::create([
            'kind'      => 'game',
            'name'      => 'Super Sus',
            'label'     => 'Super Sus',
            'is_active' => true,
        ]);

        $vilog = ServiceCategory::create([
            'kind'      => 'game',
            'name'      => 'Free Fire Vilog',
            'label'     => 'Free Fire Vilog',
            'is_active' => true,
        ]);

        $testApi = ServiceCategory::create([
            'kind'      => 'game',
            'name'      => 'Z - Test API',
            'label'     => 'Z - Test API',
            'is_active' => true,
        ]);

        foreach ([$valid, $vilog, $testApi] as $i => $cat) {
            VipService::create([
                'provider'            => VipService::PROVIDER_DIGIFLAZZ,
                'kind'                => 'game',
                'code'                => 'SKU-' . $i,
                'category'            => $cat->name,
                'name'                => 'Item ' . $i,
                'price_basic'         => 10000,
                'price_premium'       => 10000,
                'price_special'       => 10000,
                'margin_type'         => 'percent',
                'margin_value'        => 10,
                'status'              => 'available',
                'is_active'           => true,
                'service_category_id' => $cat->id,
            ]);
        }

        $this->assertFalse($valid->is_blocked_from_sale);
        $this->assertTrue($vilog->is_blocked_from_sale);
        $this->assertTrue($testApi->is_blocked_from_sale);

        $visibleIds = ServiceCategory::storefront()->pluck('id')->all();
        $this->assertContains($valid->id, $visibleIds);
        $this->assertNotContains($vilog->id, $visibleIds);
        $this->assertNotContains($testApi->id, $visibleIds);
    }

    public function test_customer_no_formatter_normalizes_each_product_type(): void
    {
        $phoneCat = ServiceCategory::create(['kind' => 'prepaid', 'name' => 'TELKOMSEL', 'label' => 'TELKOMSEL', 'input_type' => 'phone', 'is_active' => true]);
        $phoneSvc = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => 'prepaid', 'code' => 'TSEL10',
            'category' => 'TELKOMSEL', 'name' => 'Telkomsel 10k', 'price_basic' => 10000,
            'price_premium' => 10000, 'price_special' => 10000, 'status' => 'available', 'is_active' => true,
            'service_category_id' => $phoneCat->id,
        ]);

        $plnCat = ServiceCategory::create(['kind' => 'prepaid', 'name' => 'PLN', 'label' => 'PLN', 'input_type' => 'pln', 'is_active' => true]);
        $plnSvc = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => 'prepaid', 'code' => 'PLN20',
            'category' => 'PLN', 'name' => 'Token 20k', 'price_basic' => 20000,
            'price_premium' => 20000, 'price_special' => 20000, 'status' => 'available', 'is_active' => true,
            'service_category_id' => $plnCat->id,
        ]);

        $mlCat = ServiceCategory::create(['kind' => 'game', 'name' => 'MOBILE LEGENDS', 'label' => 'MOBILE LEGENDS', 'input_type' => 'game_id_zone', 'is_active' => true]);
        $mlSvc = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => 'game', 'code' => 'ML86',
            'category' => 'MOBILE LEGENDS', 'name' => '86 Diamonds', 'price_basic' => 20000,
            'price_premium' => 20000, 'price_special' => 20000, 'status' => 'available', 'is_active' => true,
            'service_category_id' => $mlCat->id,
        ]);

        $valCat = ServiceCategory::create(['kind' => 'game', 'name' => 'Valorant', 'label' => 'Valorant', 'input_type' => 'game_id', 'is_active' => true]);
        $valSvc = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => 'game', 'code' => 'VAL125',
            'category' => 'Valorant', 'name' => '125 VP', 'price_basic' => 15000,
            'price_premium' => 15000, 'price_special' => 15000, 'status' => 'available', 'is_active' => true,
            'service_category_id' => $valCat->id,
        ]);

        $tPhone = new VipTransaction(['kind' => 'prepaid', 'target' => '+62 812-3456-7890']);
        $tPhone->setRelation('service', $phoneSvc);
        $this->assertSame('081234567890', CustomerNoFormatter::format($tPhone));

        $tPln = new VipTransaction(['kind' => 'prepaid', 'target' => '1234 5678-9012']);
        $tPln->setRelation('service', $plnSvc);
        $this->assertSame('123456789012', CustomerNoFormatter::format($tPln));

        $tMl = new VipTransaction(['kind' => 'game', 'target' => ' 12345678 ', 'zone' => '(1234)']);
        $tMl->setRelation('service', $mlSvc);
        $this->assertSame('123456781234', CustomerNoFormatter::format($tMl));

        $tVal = new VipTransaction(['kind' => 'game', 'target' => 'Player#ID1']);
        $tVal->setRelation('service', $valSvc);
        $this->assertSame('Player#ID1', CustomerNoFormatter::format($tVal));
    }

    public function test_digiflazz_fulfillment_sends_normalized_customer_no_and_anti_loss_max_price(): void
    {
        config([
            'digiflazz.mode'                => 'development',
            'digiflazz.fulfillment_enabled' => true,
            'digiflazz.credentials.development' => ['username' => 'devuser', 'api_key' => 'devkey'],
        ]);

        Http::fake([
            'https://api.digiflazz.com/v1/transaction' => fn ($req) => Http::response([
                'data' => [
                    'ref_id'         => $req['ref_id'],
                    'buyer_sku_code' => 'TSEL10',
                    'customer_no'    => '081234567890',
                    'status'         => 'Sukses',
                    'rc'             => '00',
                    'sn'             => 'SN123456',
                    'price'          => 10000,
                    'message'        => 'Transaksi Sukses',
                ],
            ], 200),
        ]);

        $cat = ServiceCategory::create(['kind' => 'prepaid', 'name' => 'TELKOMSEL', 'label' => 'TELKOMSEL', 'input_type' => 'phone', 'is_active' => true]);
        $svc = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => 'prepaid', 'code' => 'TSEL10',
            'category' => 'TELKOMSEL', 'name' => 'Telkomsel 10k', 'price_basic' => 10500,
            'price_premium' => 10500, 'price_special' => 10500, 'status' => 'available', 'is_active' => true,
            'service_category_id' => $cat->id,
        ]);

        $trx = VipTransaction::create([
            'reference'      => 'TEST-001',
            'provider'       => VipService::PROVIDER_DIGIFLAZZ,
            'kind'           => 'prepaid',
            'vip_service_id' => $svc->id,
            'service_code'   => 'TSEL10',
            'service_name'   => 'Telkomsel 10k',
            'target'         => '+62 812-3456-7890',
            'quantity'       => 1,
            'cost_price'     => 10500,
            'sell_price'     => 10200, // lebih rendah dari cost_price (rugi -Rp300 < Rp50) -> ditahan di Antrean Keputusan Admin
            'status'         => VipTransaction::STATUS_PENDING,
            'payment_status' => VipTransaction::PAY_PAID,
            'channel'        => VipTransaction::CHANNEL_WEB,
        ]);

        $held = app(DigiflazzFulfillmentService::class)->fulfill($trx);
        $this->assertTrue($held->isAwaitingPriceDecision());
        Http::assertNothingSent();

        // Kasus profit >= Rp50: customer_no ternormalisasi & max_price = safe_auto_max_price (10800 - 50 = 10750)
        $trxProfit = VipTransaction::create([
            'reference'      => 'TEST-002',
            'provider'       => VipService::PROVIDER_DIGIFLAZZ,
            'kind'           => 'prepaid',
            'vip_service_id' => $svc->id,
            'service_code'   => 'TSEL10',
            'service_name'   => 'Telkomsel 10k',
            'target'         => '+62 812-3456-7890',
            'quantity'       => 1,
            'cost_price'     => 10500,
            'sell_price'     => 10800,
            'status'         => VipTransaction::STATUS_PENDING,
            'payment_status' => VipTransaction::PAY_PAID,
            'channel'        => VipTransaction::CHANNEL_WEB,
        ]);

        app(DigiflazzFulfillmentService::class)->fulfill($trxProfit);

        Http::assertSent(function ($request) {
            return $request['customer_no'] === '081234567890'
                && $request['max_price'] === 10750
                && $request['testing'] === true;
        });
    }

    public function test_checkout_requires_zone_for_mobile_legends_even_when_db_input_type_is_null(): void
    {
        config(['digiflazz.fulfillment_enabled' => true]);

        PaymentSetting::current()->update(['manual_transfer_active' => true]);
        $bank = ManualTransferAccount::create([
            'bank_name'      => 'BCA',
            'account_number' => '1234567890',
            'account_holder' => 'FAVOR',
            'is_active'      => true,
            'sort_order'     => 1,
        ]);

        $mlCat = ServiceCategory::create([
            'kind'       => 'game',
            'name'       => 'MOBILE LEGENDS',
            'label'      => 'MOBILE LEGENDS',
            'input_type' => null, // sengaja null untuk menguji fallback ProductInputResolver
            'is_active'  => true,
        ]);

        $mlSvc = VipService::create([
            'provider'            => VipService::PROVIDER_DIGIFLAZZ,
            'kind'                => 'game',
            'code'                => 'ML86',
            'category'            => 'MOBILE LEGENDS',
            'name'                => '86 Diamonds',
            'price_basic'         => 20000,
            'price_premium'       => 20000,
            'price_special'       => 20000,
            'margin_type'         => 'percent',
            'margin_value'        => 10,
            'status'              => 'available',
            'is_active'           => true,
            'service_category_id' => $mlCat->id,
        ]);

        $res = $this->postJson(route('storefront.checkout'), [
            'service_id'                 => $mlSvc->id,
            'target'                     => '12345678',
            'zone'                       => '',
            'name'                       => 'Budi',
            'email'                      => 'budi@example.com',
            'phone'                      => '081234567890',
            'payment_group'              => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel'            => 'MANUAL_TRANSFER',
            'manual_transfer_account_id' => $bank->id,
        ]);

        $res->assertStatus(422)->assertJsonValidationErrors(['zone']);
    }

    public function test_admin_bulk_margin_updates_only_digiflazz_and_show_exposes_rounding_step(): void
    {
        $role = Role::create(['name' => 'Administrator']);
        $module = Module::firstOrCreate(['slug' => 'services'], ['name' => 'Services']);
        RolePermission::create([
            'role_id'    => $role->id,
            'module_id'  => $module->id,
            'can_view'   => true,
            'can_create' => true,
            'can_edit'   => true,
            'can_delete' => true,
        ]);
        $admin = User::factory()->create(['role_id' => $role->id]);

        $digi = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => 'game', 'code' => 'ML100',
            'category' => 'MOBILE LEGENDS', 'name' => '100 DM', 'price_basic' => 10000,
            'price_premium' => 10000, 'price_special' => 10000, 'margin_type' => 'percent',
            'margin_value' => 10, 'status' => 'available', 'is_active' => true,
        ]);

        $legacy = VipService::create([
            'provider' => VipService::PROVIDER_VIPAYMENT, 'kind' => 'game', 'code' => 'LEGACY100',
            'category' => 'MOBILE LEGENDS', 'name' => '100 DM Legacy', 'price_basic' => 10000,
            'price_premium' => 10000, 'price_special' => 10000, 'margin_type' => 'percent',
            'margin_value' => 5, 'status' => 'available', 'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->postJson(route('services.bulk-margin', 'game'), [
                'category'     => 'MOBILE LEGENDS',
                'margin_type'  => 'percent',
                'margin_value' => 15,
            ])
            ->assertOk()
            ->assertJson(['updated' => 1]);

        $digi->refresh();
        $legacy->refresh();

        // Kebijakan aktif: seluruh SKU Digiflazz selalu dinormalisasi ke AUTO ProgressivePricing
        // sehingga permintaan margin manual pada bulkMargin tidak menimpa harga jual otomatis.
        $expectedSell = \App\Support\ProgressivePricing::calculateSellPrice(10000);
        $this->assertSame('flat', $digi->margin_type);
        $this->assertEquals((float) ($expectedSell - 10000), (float) $digi->margin_value);
        $this->assertSame($expectedSell, $digi->sell_price);
        $this->assertEquals(5.0, (float) $legacy->margin_value); // legacy tidak tersentuh
        $this->assertSame(0, ServicePriceHistory::where('vip_service_id', $digi->id)->count());

        $this->actingAs($admin)
            ->getJson(route('services.show', $digi))
            ->assertOk()
            ->assertJsonPath('data.provider', VipService::PROVIDER_DIGIFLAZZ)
            ->assertJsonPath('data.rounding_step', \App\Support\ProgressivePricing::roundingStepForCost((int) $digi->base_price));
    }
}
