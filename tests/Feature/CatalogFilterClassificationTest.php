<?php

namespace Tests\Feature;

use App\Models\CatalogFilter;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Services\Digiflazz\CatalogClassifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogFilterClassificationTest extends TestCase
{
    use RefreshDatabase;

    private function cat(string $name, string $kind, array $providerCategories, bool $active = true): ServiceCategory
    {
        $c = ServiceCategory::create(['kind' => $kind, 'name' => $name, 'label' => $name, 'slug' => str($name)->slug(), 'is_active' => $active, 'sort_order' => 1]);

        foreach ($providerCategories as $i => $pc) {
            VipService::create(['kind' => $kind, 'provider' => 'digiflazz', 'service_category_id' => $c->id, 'code' => str($name)->slug() . "-{$i}", 'category' => $name, 'provider_category' => $pc,
                'name' => "{$name} {$i}", 'price_basic' => 10000, 'margin_type' => 'percent', 'margin_value' => 10, 'status' => 'available', 'is_active' => true]);
        }

        return $c;
    }

    public function test_classifier_separates_game_pulsa_and_lainnya(): void
    {
        $cases = [
            ['MOBILE LEGENDS', 'game', ['Games'], 'game'],
            ['MEGAXUS', 'prepaid', ['Voucher'], 'game'],            // voucher game
            ['TELKOMSEL', 'prepaid', ['Data', 'Pulsa'], 'pulsa'],
            ['Telkomsel Telpon & SMS', 'prepaid', ['Paket SMS & Telpon'], 'telpon-sms'],
            ['AXIS', 'prepaid', ['Pulsa', 'Data', 'Aktivasi Voucher'], 'pulsa'],
            ['INDOSAT', 'prepaid', ['Data', 'Masa Aktif'], 'pulsa'],
            ['DANA', 'prepaid', ['E-Money'], 'lainnya'],
            ['PLN', 'prepaid', ['PLN'], 'pln-streaming'],
            ['K-VISION dan GOL', 'prepaid', ['TV'], 'lainnya'],
            ['Pertamina Gas', 'prepaid', ['Gas'], 'lainnya'],
            ['Google Play', 'prepaid', ['Voucher'], 'lainnya'],     // voucher digital non-game
        ];

        foreach ($cases as [$name, $kind, $pcs, $expected]) {
            $this->cat($name, $kind, $pcs);
        }

        $c = app(CatalogClassifier::class);
        foreach ($cases as [$name, $kind, $pcs, $expected]) {
            $this->assertSame($expected, $c->filterKeyFor($kind, $name, $pcs), $name);
        }

        $this->artisan('digiflazz:classify-categories')->assertSuccessful();
        $this->assertNull(ServiceCategory::where('name', 'DANA')->value('catalog_filter_id'));   // dry-run tidak menulis

        $this->artisan('digiflazz:classify-categories', ['--apply' => true])->assertSuccessful();

        foreach ($cases as [$name, , , $expected]) {
            $expectedDbKey = $expected === 'lainnya' ? CatalogFilter::FALLBACK_KEY : $expected;
            $this->assertSame($expectedDbKey, ServiceCategory::where('name', $name)->first()->catalogFilter->key, $name);
        }
    }

    public function test_wide_logos_use_contain_and_posters_use_cover(): void
    {
        $wide = ServiceCategory::create(['kind' => 'prepaid', 'name' => 'W', 'label' => 'W', 'slug' => 'w', 'is_active' => true, 'sort_order' => 1,
            'image_path' => '/assets/images/payment/dana.webp', 'image_thumb' => '/assets/images/payment/dana.webp']);       // 200x57
        $poster = ServiceCategory::create(['kind' => 'game', 'name' => 'P', 'label' => 'P', 'slug' => 'p', 'is_active' => true, 'sort_order' => 2,
            'image_path' => '/assets/topup/games/zepeto.webp', 'image_thumb' => '/assets/topup/games/zepeto.webp']);          // 360x480
        $none = ServiceCategory::create(['kind' => 'game', 'name' => 'N', 'label' => 'N', 'slug' => 'n', 'is_active' => true, 'sort_order' => 3]);

        $this->assertSame('contain', $wide->image_fit);
        $this->assertSame('cover', $poster->image_fit);
        $this->assertSame('cover', $none->image_fit);
    }
}
