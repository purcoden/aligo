<?php

namespace Tests\Feature;

use App\Services\Digiflazz\DigiflazzClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Menguji formula signature terhadap nilai MD5 literal (dihitung terpisah dengan
 * md5sum), bukan dengan memanggil md5() lagi, memakai kredensial fixture palsu.
 */
class DigiflazzSignatureTest extends TestCase
{
    private const SIGN_PRICELIST = 'c99ea7c07cdbb3a83c3baaacfb75730f'; // md5("fixtureuser"."fixturekey"."pricelist")
    private const SIGN_DEPO = 'ad69ae1c2e0114ff4537537e5fc8e03b';      // md5("fixtureuser"."fixturekey"."depo")

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'digiflazz.mode' => 'development',
            'digiflazz.pricelist_credentials' => 'mode', // isolasi dari nilai .env
            'digiflazz.base_url' => 'https://api.digiflazz.com/v1',
            'digiflazz.ca_bundle' => null,
            'digiflazz.credentials.development' => ['username' => 'fixtureuser', 'api_key' => 'fixturekey'],
            'digiflazz.retry_sleep_ms' => 0,
        ]);
        config(['cache.stores.file.path' => sys_get_temp_dir() . '/favor-test-cache-' . static::class]);
        Cache::store('file')->flush();
    }

    public function test_price_list_signature_matches_documented_formula(): void
    {
        Http::fake(['*' => Http::response(['data' => []])]);

        app(DigiflazzClient::class)->priceList([], true);

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/price-list')
            && $r->method() === 'POST'
            && $r->data() === ['username' => 'fixtureuser', 'sign' => self::SIGN_PRICELIST, 'cmd' => 'prepaid']);
    }

    public function test_balance_signature_matches_documented_formula(): void
    {
        Http::fake(['*' => Http::response(['data' => ['deposit' => 1]])]);

        app(DigiflazzClient::class)->balance();

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/cek-saldo')
            && $r->data() === ['username' => 'fixtureuser', 'sign' => self::SIGN_DEPO, 'cmd' => 'deposit']);
    }

    public function test_signature_is_identical_across_filters_and_uses_json_content_type(): void
    {
        Http::fake(['*' => Http::response(['data' => []])]);

        app(DigiflazzClient::class)->priceList(['brand' => 'XL', 'category' => 'Pulsa'], true);

        Http::assertSent(fn ($r) => $r['sign'] === self::SIGN_PRICELIST
            && $r['brand'] === 'XL'
            && str_contains($r->header('Content-Type')[0] ?? '', 'application/json'));
    }

    public function test_price_list_parses_documented_response_shape(): void
    {
        Http::fake(['*' => Http::response(['data' => [[
            'product_name' => 'Xl 100.000', 'category' => 'Pulsa', 'brand' => 'XL', 'type' => 'Umum',
            'seller_name' => 'PT. ABC', 'price' => 98000, 'buyer_sku_code' => 'X100',
            'buyer_product_status' => true, 'seller_product_status' => true, 'unlimited_stock' => true,
            'stock' => 0, 'multi' => true, 'start_cut_off' => '23:45', 'end_cut_off' => '00:15', 'desc' => 'x',
        ]]])]);

        $r = app(DigiflazzClient::class)->priceList([], true);

        $this->assertCount(1, $r['items']);
        $this->assertSame('X100', $r['items'][0]['buyer_sku_code']);
    }
}
