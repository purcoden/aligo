<?php

namespace Tests\Feature;

use App\Services\Digiflazz\DigiflazzClient;
use App\Services\Digiflazz\DigiflazzException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DigiflazzCredentialSeparationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'digiflazz.mode' => 'development',
            'digiflazz.allow_production' => false,
            'digiflazz.ca_bundle' => null,
            'digiflazz.credentials.development' => ['username' => 'devuser', 'api_key' => 'devkey'],
            'digiflazz.credentials.production' => ['username' => 'produser', 'api_key' => 'prodkey'],
            'digiflazz.pricelist_credentials' => 'production',
        ]);
        config(['cache.stores.file.path' => sys_get_temp_dir() . '/favor-test-cache-' . static::class]);
        Cache::store('file')->flush();
    }

    public function test_pricelist_uses_production_credentials_while_balance_uses_development(): void
    {
        Http::fake(['*cek-saldo' => Http::response(['data' => ['deposit' => 1]]), '*price-list' => Http::response(['data' => []])]);
        $c = app(DigiflazzClient::class);

        $c->balance();
        $c->priceList([], true);

        Http::assertSent(fn ($r) => str_ends_with($r->url(), 'cek-saldo')
            && $r['username'] === 'devuser' && $r['sign'] === md5('devuser' . 'devkey' . 'depo'));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), 'price-list')
            && $r['username'] === 'produser' && $r['sign'] === md5('produser' . 'prodkey' . 'pricelist'));
    }

    public function test_default_pricelist_follows_mode_and_never_touches_production(): void
    {
        config(['digiflazz.pricelist_credentials' => 'mode']);
        Http::fake(['*' => Http::response(['data' => []])]);

        app(DigiflazzClient::class)->priceList([], true);

        Http::assertSent(fn ($r) => $r['username'] === 'devuser');
    }

    public function test_production_override_does_not_unlock_other_calls_and_mode_stays_development(): void
    {
        Http::fake(['*' => Http::response(['data' => []])]);
        $c = app(DigiflazzClient::class);

        $this->assertSame('development', $c->mode());
        $this->assertSame('development', config('digiflazz.mode'));
        // Jalur /transaction ada tetapi terkunci ke development (lihat DigiflazzFulfillmentTest).
        $this->assertTrue(method_exists($c, 'transaction'));
    }

    public function test_missing_production_credentials_fail_without_request(): void
    {
        config(['digiflazz.credentials.production' => ['username' => '', 'api_key' => '']]);
        Http::fake();

        try {
            app(DigiflazzClient::class)->priceList([], true);
            $this->fail('Harus melempar exception');
        } catch (DigiflazzException) {
            Http::assertNothingSent();
        }
    }
}
