<?php

namespace Tests\Unit;

use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Digiflazz\CustomerNoFormatter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerNoFormatterTest extends TestCase
{
    use RefreshDatabase;

    private function makeTransaction(string $slug, string $inputType, string $target, ?string $zone = null): VipTransaction
    {
        $category = ServiceCategory::create([
            'name' => ucfirst($slug),
            'label' => ucfirst($slug),
            'slug' => $slug,
            'kind' => VipService::KIND_GAME,
            'input_type' => $inputType,
            'is_active' => true,
        ]);

        $service = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $category->id,
            'category' => $category->name,
            'code' => 'sku_' . $slug,
            'name' => 'Test SKU',
            'kind' => VipService::KIND_GAME,
            'price_basic' => 10000,
            'sell_price' => 10500,
            'status' => 'available',
            'is_active' => true,
        ]);

        $tx = new VipTransaction([
            'kind' => VipService::KIND_GAME,
            'target' => $target,
            'zone' => $zone,
        ]);
        $tx->setRelation('service', $service);

        return $tx;
    }

    public function test_game_id_server_text_formats_with_pipe_separator(): void
    {
        foreach (['ragnarok-x-next-generation', 'ragnarok-m-eternal-love', 'tower-of-fantasy', 'punishing-gray-raven'] as $slug) {
            $tx = $this->makeTransaction($slug, 'game_id_server_text', '12345678', 'Valhalla');
            $this->assertSame('12345678|Valhalla', CustomerNoFormatter::format($tx), "Failed for {$slug}");
        }
    }

    public function test_game_id_server_text_strips_extra_pipe_characters(): void
    {
        $tx = $this->makeTransaction('ragnarok-x-next-generation', 'game_id_server_text', '12345|', '|Odin');
        $this->assertSame('12345|Odin', CustomerNoFormatter::format($tx));
    }

    public function test_game_id_single_input_returns_trimmed_target(): void
    {
        foreach (['undawn', 'metal-slug-awakening', 'teamfight-tactics-mobile', 'pokemon-unite', 'afk-journey', 'racing-master'] as $slug) {
            $tx = $this->makeTransaction($slug, 'game_id', '  987654321  ', null);
            $this->assertSame('987654321', CustomerNoFormatter::format($tx), "Failed for {$slug}");
        }
    }
}
