<?php

namespace Tests\Feature;

use App\Models\CatalogFilter;
use App\Models\ManualTransferAccount;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Digiflazz\CustomerNoFormatter;
use App\Support\DataTujuanField;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DigiflazzCatalogRefinementTest extends TestCase
{
    use RefreshDatabase;

    public function test_priority_brand_input_types_resolve_correctly(): void
    {
        $this->assertSame('game_id_server', CustomerNoFormatter::inputTypeFor('game', 'Genshin Impact'));
        $this->assertSame('game_id_server', CustomerNoFormatter::inputTypeFor('game', 'Honkai Star Rail'));
        $this->assertSame('game_id_zone', CustomerNoFormatter::inputTypeFor('game', 'Magic Chess'));
        $this->assertSame('game_id_zone', CustomerNoFormatter::inputTypeFor('game', 'MOBILE LEGENDS'));
        $this->assertSame('game_id', CustomerNoFormatter::inputTypeFor('game', 'Eggy Party'));
        $this->assertSame('game_id', CustomerNoFormatter::inputTypeFor('game', 'Super Sus'));
        $this->assertSame('phone', CustomerNoFormatter::inputTypeFor('prepaid', 'XL'));
    }

    public function test_customer_no_formatter_outputs_uid_pipe_server_for_game_id_server(): void
    {
        $category = ServiceCategory::create([
            'name'           => 'Genshin Impact',
            'label'          => 'Genshin Impact',
            'slug'           => 'genshin-impact-fmt',
            'kind'           => VipService::KIND_GAME,
            'input_type'     => 'game_id_server',
            'server_options' => "Asia|os_asia\nAmerica|os_usa\nEurope|os_euro\nTW, HK, MO|os_cht",
            'is_active'      => true,
        ]);

        $service = VipService::create([
            'service_category_id' => $category->id,
            'provider'            => VipService::PROVIDER_DIGIFLAZZ,
            'kind'                => VipService::KIND_GAME,
            'code'                => 'GI60',
            'provider_sku'        => 'GI60',
            'name'                => 'Genshin Impact 60 Genesis Crystals',
            'category'            => 'Genshin Impact',
            'price_basic'         => 14000,
            'price_premium'       => 14000,
            'price_special'       => 14000,
            'sell_price'          => 16000,
            'status'              => 'available',
            'is_active'           => true,
        ]);

        $trx = new VipTransaction([
            'vip_service_id' => $service->id,
            'kind'           => VipService::KIND_GAME,
            'target'         => ' 812345678 ',
            'zone'           => ' os_asia ',
        ]);
        $trx->setRelation('service', $service);

        $this->assertSame('812345678|os_asia', CustomerNoFormatter::format($trx));

        // Stray pipes inside user input are sanitized
        $trx->target = '812345|678';
        $trx->zone   = '|os_usa';
        $this->assertSame('812345678|os_usa', CustomerNoFormatter::format($trx));

        // Server choices parser exposes all 4 HoYoverse servers
        $choices = $category->server_choices;
        $this->assertSame(['os_asia', 'os_usa', 'os_euro', 'os_cht'], array_column($choices, 'value'));
    }

    public function test_customer_no_formatter_for_magic_chess_eggy_party_super_sus_and_xl(): void
    {
        $makeTrx = function (string $catName, string $kind, string $inputType, string $target, ?string $zone = null): VipTransaction {
            $cat = ServiceCategory::create([
                'name'       => $catName,
                'label'      => $catName,
                'slug'       => strtolower(str_replace(' ', '-', $catName)) . '-' . uniqid(),
                'kind'       => $kind,
                'input_type' => $inputType,
                'is_active'  => true,
            ]);
            $svc = VipService::create([
                'service_category_id' => $cat->id,
                'provider'            => VipService::PROVIDER_DIGIFLAZZ,
                'kind'                => $kind,
                'code'                => 'SKU-' . uniqid(),
                'name'                => $catName . ' Item',
                'category'            => $catName,
                'price_basic'         => 10000,
                'price_premium'       => 10000,
                'price_special'       => 10000,
                'sell_price'          => 11000,
                'status'              => 'available',
                'is_active'           => true,
            ]);
            $trx = new VipTransaction([
                'vip_service_id' => $svc->id,
                'kind'           => $kind,
                'target'         => $target,
                'zone'           => $zone,
            ]);
            $trx->setRelation('service', $svc);

            return $trx;
        };

        $this->assertSame('123456781234', CustomerNoFormatter::format($makeTrx('Magic Chess', 'game', 'game_id_zone', '12345678', '(1234)')));
        $this->assertSame('987654321', CustomerNoFormatter::format($makeTrx('Eggy Party', 'game', 'game_id', '987654321')));
        $this->assertSame('555666777', CustomerNoFormatter::format($makeTrx('Super Sus', 'game', 'game_id', '555666777')));
        $this->assertSame('081712345678', CustomerNoFormatter::format($makeTrx('XL', 'prepaid', 'phone', '+62 817-1234-5678')));
    }

    public function test_checkout_requires_server_for_game_id_server_and_exposes_dropdown_spec(): void
    {
        config(['digiflazz.fulfillment_enabled' => true]);

        $spec = DataTujuanField::spec('game_id_server');
        $this->assertTrue($spec['hasZone']);
        $this->assertTrue($spec['zoneRequired']);
        $this->assertTrue($spec['zoneDropdown']);

        $category = ServiceCategory::create([
            'name'           => 'Honkai Star Rail',
            'label'          => 'Honkai Star Rail',
            'slug'           => 'honkai-star-rail-req',
            'kind'           => VipService::KIND_GAME,
            'input_type'     => 'game_id_server',
            'server_options' => "Asia|os_asia\nAmerica|os_usa\nEurope|os_euro\nTW, HK, MO|os_cht",
            'is_active'      => true,
        ]);

        $service = VipService::create([
            'service_category_id' => $category->id,
            'provider'            => VipService::PROVIDER_DIGIFLAZZ,
            'kind'                => VipService::KIND_GAME,
            'code'                => 'HSR60',
            'name'                => 'Honkai Star Rail 60 Oneiric Shard',
            'category'            => 'Honkai Star Rail',
            'price_basic'         => 14000,
            'price_premium'       => 14000,
            'price_special'       => 14000,
            'sell_price'          => 16000,
            'status'              => 'available',
            'is_active'           => true,
        ]);

        $account = ManualTransferAccount::create([
            'bank_name'      => 'BCA',
            'bank_code'      => 'bca',
            'account_number' => '1234567890',
            'account_holder' => 'PT ALIGO',
            'is_active'      => true,
            'sort_order'     => 1,
        ]);

        // Missing server (zone) must fail validation with 422
        $this->postJson('/checkout', [
            'service_id'                 => $service->id,
            'target'                     => '800123456',
            'zone'                       => '',
            'payment_group'              => VipTransaction::GROUP_MANUAL_TRANSFER,
            'manual_transfer_account_id' => $account->id,
            'name'                       => 'Budi',
            'email'                      => 'budi@example.com',
            'phone'                      => '081234567890',
        ])->assertStatus(422)->assertJsonValidationErrors(['zone']);

        // Storefront product page renders all 4 HoYoverse servers
        $this->get(route('storefront.product', $category->slug))
            ->assertOk()
            ->assertSee('os_asia')
            ->assertSee('os_usa')
            ->assertSee('os_euro')
            ->assertSee('os_cht');
    }

    public function test_inactive_categories_are_hidden_from_storefront_while_products_and_transactions_stay_intact(): void
    {
        CatalogFilter::ensureDefaults();
        $filters = CatalogFilter::all()->keyBy('key');

        $activeCat = ServiceCategory::create([
            'name'              => 'MOBILE LEGENDS',
            'label'             => 'MOBILE LEGENDS',
            'slug'              => 'mobile-legends-active',
            'kind'              => VipService::KIND_GAME,
            'catalog_filter_id' => $filters['game']->id,
            'input_type'        => 'game_id_zone',
            'is_active'         => true,
        ]);

        $inactiveCat = ServiceCategory::create([
            'name'              => 'Mobile Legends Indonesia',
            'label'             => 'Mobile Legends Indonesia',
            'slug'              => 'mobile-legends-seed-inactive',
            'kind'              => VipService::KIND_GAME,
            'catalog_filter_id' => $filters['game']->id,
            'is_active'         => false,
        ]);

        VipService::create([
            'service_category_id' => $activeCat->id,
            'provider'            => VipService::PROVIDER_DIGIFLAZZ,
            'kind'                => VipService::KIND_GAME,
            'code'                => 'ML5',
            'name'                => 'ML 5 Diamond',
            'category'            => 'MOBILE LEGENDS',
            'price_basic'         => 1500,
            'price_premium'       => 1500,
            'price_special'       => 1500,
            'sell_price'          => 1700,
            'status'              => 'available',
            'is_active'           => true,
        ]);

        $oldSvc = VipService::create([
            'service_category_id' => $inactiveCat->id,
            'provider'            => VipService::PROVIDER_DIGIFLAZZ,
            'kind'                => VipService::KIND_GAME,
            'code'                => 'MOBILE_LEGENDS_INDONESIA_STD',
            'name'                => 'Mobile Legends Indonesia — Paket Populer',
            'category'            => 'Mobile Legends Indonesia',
            'price_basic'         => 14000,
            'price_premium'       => 14000,
            'price_special'       => 14000,
            'sell_price'          => 14000,
            'status'              => 'empty',
            'is_active'           => true,
        ]);

        $trx = VipTransaction::create([
            'reference'      => 'ALG-HIST-001',
            'kind'           => VipService::KIND_GAME,
            'vip_service_id' => $oldSvc->id,
            'service_code'   => $oldSvc->code,
            'service_name'   => $oldSvc->name,
            'target'         => '12345678',
            'cost_price'     => 14000,
            'sell_price'     => 14000,
            'status'         => VipTransaction::STATUS_SUCCESS,
            'payment_status' => VipTransaction::PAY_PAID,
            'channel'        => VipTransaction::CHANNEL_WEB,
        ]);

        // Storefront homepage shows active category and hides inactive duplicate
        $this->get(route('storefront.home'))
            ->assertOk()
            ->assertSee('MOBILE LEGENDS')
            ->assertDontSee('Mobile Legends Indonesia');

        // Old product and transaction history remain intact
        $this->assertDatabaseHas('vip_services', ['code' => 'MOBILE_LEGENDS_INDONESIA_STD']);
        $this->assertDatabaseHas('vip_transactions', ['reference' => $trx->reference]);
    }

    public function test_mapped_category_images_physically_exist_on_disk(): void
    {
        $configured = (array) config('digiflazz.category_images', []);
        $this->assertNotEmpty($configured);

        foreach ($configured as $brand => $path) {
            $this->assertStringNotContainsString(
                'nesstatopup/products/',
                (string) $path,
                "Kategori {$brand} masih menunjuk ke folder gambar original hijau."
            );

            $abs = public_path(ltrim((string) $path, '/'));
            $this->assertFileExists($abs, "Gambar kategori {$brand} tidak ditemukan: {$path}");
            $this->assertGreaterThan(0, filesize($abs), "Gambar kategori {$brand} kosong (0 byte): {$path}");
        }

        // Pastikan seluruh 110 gambar versi biru tetap lengkap (105 awal + 5 produk baru) dan folder hijau lama sudah tidak ada
        $blueDir = public_path('assets/recovered/nesstatopup/products-blue');
        $this->assertDirectoryExists($blueDir);
        $this->assertCount(110, glob($blueDir . DIRECTORY_SEPARATOR . '*') ?: []);
        $this->assertDirectoryDoesNotExist(public_path('assets/recovered/nesstatopup/products'));
    }
}
