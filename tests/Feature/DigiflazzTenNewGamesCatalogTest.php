<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Services\Digiflazz\CustomerNoFormatter;
use App\Services\Digiflazz\DigiflazzPricingPolicy;
use Database\Seeders\DigiflazzTenNewGamesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DigiflazzTenNewGamesCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_ten_new_games_seed_idempotently_with_55_unique_skus_and_healthy_margins(): void
    {
        $this->seed(DigiflazzTenNewGamesSeeder::class);
        // Seed twice to guarantee zero duplication
        $this->seed(DigiflazzTenNewGamesSeeder::class);

        $this->assertSame(10, ServiceCategory::where('kind', VipService::KIND_GAME)->count());
        $this->assertSame(55, VipService::where('provider', VipService::PROVIDER_DIGIFLAZZ)->count());

        // Apply official ALIGO competitive pricing policy
        $result = app(DigiflazzPricingPolicy::class)->run(true);
        $this->assertSame(55, $result['evaluated']);
        $this->assertSame(0, $result['skipped_unsafe']);

        foreach (VipService::where('provider', VipService::PROVIDER_DIGIFLAZZ)->get() as $svc) {
            $profit = $svc->sell_price - $svc->price_basic;
            $this->assertGreaterThan(0, $profit, "SKU {$svc->code} has non-positive profit");
            $this->assertSame(0, $svc->sell_price % 100, "SKU {$svc->code} not rounded to Rp100");
            $this->assertTrue((bool) $svc->unlimited_stock);
            $this->assertTrue((bool) $svc->buyer_product_status);
            $this->assertTrue((bool) $svc->seller_product_status);
        }
    }

    public function test_input_types_for_all_ten_new_games_are_configured_correctly(): void
    {
        $this->assertSame('game_id_server', CustomerNoFormatter::inputTypeFor(VipService::KIND_GAME, 'Wuthering Waves', ['Games']));
        $this->assertSame('game_id_server', CustomerNoFormatter::inputTypeFor(VipService::KIND_GAME, 'Ragnarok Origin', ['Games']));
        $this->assertSame('game_id', CustomerNoFormatter::inputTypeFor(VipService::KIND_GAME, 'Arena Breakout', ['Games']));
        $this->assertSame('game_id', CustomerNoFormatter::inputTypeFor(VipService::KIND_GAME, 'Honkai Impact 3', ['Games']));
        $this->assertSame('game_id', CustomerNoFormatter::inputTypeFor(VipService::KIND_GAME, 'Free Fire Max', ['Games']));
        $this->assertSame('game_id', CustomerNoFormatter::inputTypeFor(VipService::KIND_GAME, 'Growtopia', ['Games']));
        $this->assertSame('game_id', CustomerNoFormatter::inputTypeFor(VipService::KIND_GAME, 'Whiteout Survival Frost Star', ['Games']));
        $this->assertSame('game_id', CustomerNoFormatter::inputTypeFor(VipService::KIND_GAME, 'Marvel Rivals', ['Games']));
        $this->assertSame('game_id', CustomerNoFormatter::inputTypeFor(VipService::KIND_GAME, 'Sausage Man', ['Games']));
        $this->assertSame('game_id', CustomerNoFormatter::inputTypeFor(VipService::KIND_GAME, 'League of Legends PC', ['Games']));
    }
}
