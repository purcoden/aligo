<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\VipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DigiflazzCategoryImagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_configured_local_image_really_exists_and_is_an_image(): void
    {
        foreach (config('digiflazz.category_images') as $name => $path) {
            $file = public_path($path);
            $this->assertFileExists($file, "Gambar untuk {$name} tidak ada: {$path}");
            $this->assertTrue(@getimagesize($file) !== false, "{$path} bukan gambar valid");
        }
    }

    public function test_assign_command_sets_only_empty_images_and_never_touches_pricing_or_status(): void
    {
        config(['digiflazz.category_images' => [
            'AXIS' => 'assets/topupgamez/products/axis.webp',
            'XL' => 'assets/topupgamez/products/xl.webp',
            'GHOST' => 'assets/topupgamez/products/tidak-ada.webp',
        ]]);

        $axis = ServiceCategory::create(['kind' => 'prepaid', 'name' => 'AXIS', 'label' => 'AXIS', 'slug' => 'axis', 'is_active' => true, 'sort_order' => 1, 'provider_brand' => 'AXIS']);
        $xl = ServiceCategory::create(['kind' => 'prepaid', 'name' => 'XL', 'label' => 'XL', 'slug' => 'xl', 'is_active' => true, 'sort_order' => 2, 'image_path' => '/assets/topupgamez/products/xl-data.webp', 'image_thumb' => '/assets/topupgamez/products/xl-data.webp']);
        $ghost = ServiceCategory::create(['kind' => 'prepaid', 'name' => 'GHOST', 'label' => 'GHOST', 'slug' => 'ghost', 'is_active' => true, 'sort_order' => 3]);
        $svc = VipService::create(['kind' => 'prepaid', 'provider' => 'digiflazz', 'service_category_id' => $axis->id, 'code' => 'A1', 'category' => 'AXIS', 'name' => 'Axis 1',
            'price_basic' => 10000, 'margin_type' => 'percent', 'margin_value' => 10, 'status' => 'available', 'is_active' => true]);
        $before = $svc->fresh()->only(['price_basic', 'sell_price', 'margin_type', 'margin_value', 'status', 'is_active', 'provider', 'code', 'stock']);

        $this->artisan('digiflazz:assign-category-images')->assertSuccessful();
        $this->assertNull($axis->fresh()->image_path);   // dry-run tidak menulis

        $this->artisan('digiflazz:assign-category-images', ['--apply' => true])->assertSuccessful();

        $this->assertSame('/assets/topupgamez/products/axis.webp', $axis->fresh()->image_path);
        $this->assertSame('/assets/topupgamez/products/axis.webp', $axis->fresh()->image_thumb);
        $this->assertSame('/assets/topupgamez/products/xl-data.webp', $xl->fresh()->image_path);   // tidak ditimpa
        $this->assertNull($ghost->fresh()->image_path);                                            // file tidak ada: tidak dipasang
        $this->assertSame($before, $svc->fresh()->only(array_keys($before)));                      // harga/margin/status/stok tidak berubah
        $this->assertStringContainsString('assets/topupgamez/products/axis.webp', (string) $axis->fresh()->display_image);
    }

    public function test_admin_service_list_exposes_the_image_in_use(): void
    {
        $cat = ServiceCategory::create(['kind' => 'game', 'name' => 'MOBILE LEGENDS', 'label' => 'MOBILE LEGENDS', 'slug' => 'mobile-legends', 'is_active' => true, 'sort_order' => 1,
            'image_path' => '/assets/topupgamez/products/mobile-legends-indonesia.webp', 'image_thumb' => '/assets/topupgamez/products/mobile-legends-indonesia.webp']);
        $noImg = ServiceCategory::create(['kind' => 'game', 'name' => 'Aniimo', 'label' => 'Aniimo', 'slug' => 'aniimo', 'is_active' => true, 'sort_order' => 2]);
        foreach ([[$cat, 'ML20'], [$noImg, 'AN1']] as [$c, $code]) {
            VipService::create(['kind' => 'game', 'provider' => 'digiflazz', 'service_category_id' => $c->id, 'code' => $code, 'category' => $c->name, 'name' => $code,
                'price_basic' => 10000, 'margin_type' => 'percent', 'margin_value' => 10, 'status' => 'available', 'is_active' => true]);
        }

        $role = \App\Models\Role::create(['name' => 'Administrator']);
        $moduleId = \Illuminate\Support\Facades\DB::table('modules')->where('slug', 'services')->value('id')
            ?: \Illuminate\Support\Facades\DB::table('modules')->insertGetId(['name' => 'Services', 'slug' => 'services', 'created_at' => now(), 'updated_at' => now()]);
        \Illuminate\Support\Facades\DB::table('role_permissions')->insert(['role_id' => $role->id, 'module_id' => $moduleId, 'can_view' => 1, 'can_create' => 1, 'can_edit' => 1, 'can_delete' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $admin = User::factory()->create(['role_id' => $role->id]);

        $rows = collect($this->actingAs($admin)->getJson('/admin/services/game?length=50', ['Accept' => 'application/json'])->assertOk()->json('data'))->keyBy('code');
        $this->assertStringContainsString('mobile-legends-indonesia.webp', (string) $rows['ML20']['image']);
        $this->assertNull($rows['AN1']['image']);   // tanpa gambar: dilaporkan jujur, tanpa placeholder palsu
    }
}
