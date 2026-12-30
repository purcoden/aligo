<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\ServiceCategory;
use App\Models\ServiceCountryMapping;
use App\Models\User;
use App\Models\VipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminCatalogVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        $role = Role::create(['name' => 'Super Admin']);

        foreach (['services', 'service-categories', 'transactions', 'admin-manual-orders'] as $slug) {
            $moduleId = DB::table('modules')->where('slug', $slug)->value('id')
                ?? DB::table('modules')->insertGetId([
                    'name'       => ucfirst($slug),
                    'slug'       => $slug,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

            DB::table('role_permissions')->updateOrInsert(
                ['role_id' => $role->id, 'module_id' => $moduleId],
                [
                    'can_view'   => 1,
                    'can_create' => 1,
                    'can_edit'   => 1,
                    'can_delete' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }

        return User::factory()->create(['role_id' => $role->id]);
    }

    /**
     * @return array{catId: ServiceCategory, catMy: ServiceCategory, catTh: ServiceCategory, svcId: VipService, sharedPubg: VipService}
     */
    private function seedCatalog(): array
    {
        $catId = ServiceCategory::create([
            'kind'         => VipService::KIND_GAME,
            'country_code' => null,
            'name'         => 'Crossfire',
            'label'        => 'Crossfire',
            'slug'         => 'crossfire',
            'is_active'    => true,
            'sort_order'   => 1,
        ]);

        $svcId = VipService::create([
            'kind'                => VipService::KIND_GAME,
            'provider'            => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $catId->id,
            'country_scope'       => VipService::SCOPE_ID,
            'code'                => 'cf_60_id',
            'category'            => 'Crossfire',
            'provider_category'   => 'Games',
            'name'                => 'Crossfire 60 Gems',
            'price_basic'         => 10000,
            'margin_type'         => 'flat',
            'margin_value'        => 400,
            'sell_price'          => 10400,
            'status'              => 'available',
            'is_active'           => true,
            'unlimited_stock'     => true,
        ]);

        $catMy = ServiceCategory::create([
            'kind'         => VipService::KIND_GAME,
            'country_code' => 'MY',
            'name'         => 'PUBG Mobile (Malaysia)',
            'label'        => 'PUBG Mobile (Malaysia)',
            'slug'         => 'pubg-mobile-malaysia',
            'is_active'    => true,
            'sort_order'   => 2,
        ]);

        $catTh = ServiceCategory::create([
            'kind'         => VipService::KIND_GAME,
            'country_code' => 'TH',
            'name'         => 'PUBG Mobile (Thailand)',
            'label'        => 'PUBG Mobile (Thailand)',
            'slug'         => 'pubg-mobile-thailand',
            'is_active'    => true,
            'sort_order'   => 3,
        ]);

        // Shared Global SKU: service_category_id menunjuk MY, tetapi dipetakan ke MY & TH lewat service_country_mappings
        $sharedPubg = VipService::create([
            'kind'                => VipService::KIND_GAME,
            'provider'            => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $catMy->id,
            'country_scope'       => VipService::SCOPE_INTL,
            'code'                => 'pubg_global_60',
            'category'            => 'PUBG MOBILE',
            'provider_category'   => 'Games',
            'name'                => 'PUBG Mobile Global 60 UC',
            'price_basic'         => 15000,
            'margin_type'         => 'flat',
            'margin_value'        => 600,
            'sell_price'          => 15600,
            'status'              => 'available',
            'is_active'           => true,
            'unlimited_stock'     => true,
        ]);

        foreach ([[$catMy, 'MY'], [$catTh, 'TH']] as [$cat, $cc]) {
            ServiceCountryMapping::create([
                'service_category_id' => $cat->id,
                'vip_service_id'      => $sharedPubg->id,
                'country_code'        => $cc,
                'region_badge'        => $cc,
                'region_note'         => $cc,
                'is_active'           => true,
            ]);
        }

        return compact('catId', 'catMy', 'catTh', 'svcId', 'sharedPubg');
    }

    public function test_admin_service_categories_reports_accurate_counts_for_mapped_international_categories_and_filters_by_country(): void
    {
        $admin = $this->createAdmin();
        $this->seedCatalog();

        $all = $this->actingAs($admin)
            ->getJson(route('service-categories.index', 'game'))
            ->assertOk();

        $rows = collect($all->json('data'))->keyBy('slug');
        $this->assertSame(1, $rows['crossfire']['services_count']);
        $this->assertFalse($rows['crossfire']['is_international']);

        // Shared Global SKU kategori Thailand sebelumnya menampilkan 0; kini harus akurat 1
        $this->assertSame(1, $rows['pubg-mobile-thailand']['services_count']);
        $this->assertTrue($rows['pubg-mobile-thailand']['is_international']);
        $this->assertSame('TH', $rows['pubg-mobile-thailand']['country_code']);

        // Filter country=INTL hanya mengembalikan MY & TH
        $intl = $this->actingAs($admin)
            ->getJson(route('service-categories.index', 'game') . '?country=INTL')
            ->assertOk();
        $this->assertSame(2, $intl->json('recordsFiltered'));

        // Filter country=TH hanya mengembalikan PUBG Mobile (Thailand)
        $th = $this->actingAs($admin)
            ->getJson(route('service-categories.index', 'game') . '?country=TH')
            ->assertOk();
        $this->assertSame(1, $th->json('recordsFiltered'));
        $this->assertSame('pubg-mobile-thailand', $th->json('data.0.slug'));
    }

    public function test_admin_services_can_filter_search_toggle_and_edit_international_and_shared_global_skus(): void
    {
        $admin = $this->createAdmin();
        $seeded = $this->seedCatalog();

        // 1. Halaman HTML menampilkan semua kategori (termasuk PUBG Mobile Thailand) & filter Wilayah
        $html = $this->actingAs($admin)
            ->get(route('services.index', 'game'))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('PUBG Mobile (Thailand)', $html);
        $this->assertStringContainsString('id="filterCountry"', $html);

        // 2. Filter ?category_id={catTh->id} menemukan shared Global SKU pubg_global_60
        $byCatId = $this->actingAs($admin)
            ->getJson(route('services.index', 'game') . '?category_id=' . $seeded['catTh']->id)
            ->assertOk();
        $this->assertSame(1, $byCatId->json('recordsFiltered'));
        $this->assertSame('pubg_global_60', $byCatId->json('data.0.code'));
        $this->assertSame('PUBG Mobile (Thailand)', $byCatId->json('data.0.category'));
        $this->assertSame(['MY', 'TH'], $byCatId->json('data.0.countries'));

        // 3. Filter ?country=TH dan pencarian ?q=Thailand juga menemukan shared Global SKU
        $byCountry = $this->actingAs($admin)
            ->getJson(route('services.index', 'game') . '?country=TH')
            ->assertOk();
        $this->assertSame(1, $byCountry->json('recordsFiltered'));
        $this->assertSame('pubg_global_60', $byCountry->json('data.0.code'));

        $bySearch = $this->actingAs($admin)
            ->getJson(route('services.index', 'game') . '?q=Thailand')
            ->assertOk();
        $this->assertSame(1, $bySearch->json('recordsFiltered'));
        $this->assertSame('pubg_global_60', $bySearch->json('data.0.code'));

        // 4. Filter ?country=ID hanya mengembalikan produk Indonesia (Crossfire)
        $byId = $this->actingAs($admin)
            ->getJson(route('services.index', 'game') . '?country=ID')
            ->assertOk();
        $this->assertSame(1, $byId->json('recordsFiltered'));
        $this->assertSame('cf_60_id', $byId->json('data.0.code'));

        // 5. Toggle aktif/nonaktif SKU baru bekerja tanpa menyentuh produk lama
        $this->actingAs($admin)
            ->patchJson(route('services.toggle', $seeded['sharedPubg']->id))
            ->assertOk()
            ->assertJson(['is_active' => false]);

        $this->assertFalse($seeded['sharedPubg']->fresh()->is_active);
        $this->assertTrue($seeded['svcId']->fresh()->is_active);
    }
}
