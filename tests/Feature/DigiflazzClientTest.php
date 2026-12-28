<?php

namespace Tests\Feature;

use App\Services\Digiflazz\DigiflazzClient;
use App\Services\Digiflazz\DigiflazzException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DigiflazzClientTest extends TestCase
{
    private const USER = 'testuser';
    private const KEY = 'test-key-not-real-0123456789';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'digiflazz.mode' => 'development',
            'digiflazz.pricelist_credentials' => 'mode', // isolasi dari nilai .env
            'digiflazz.allow_production' => false,
            'digiflazz.base_url' => 'https://api.digiflazz.com/v1',
            'digiflazz.ca_bundle' => null,
            'digiflazz.credentials.development' => ['username' => self::USER, 'api_key' => self::KEY],
            'digiflazz.credentials.production' => ['username' => 'produser', 'api_key' => 'prod-key'],
            'digiflazz.retry_sleep_ms' => 0,
        ]);
        config(['cache.stores.file.path' => sys_get_temp_dir() . '/favor-test-cache-' . static::class]);
        Cache::store('file')->flush();
    }

    public function test_balance_sends_documented_signature_and_parses_data(): void
    {
        Http::fake(['api.digiflazz.com/v1/cek-saldo' => Http::response(['data' => ['deposit' => 12345]])]);

        $this->assertSame(12345, app(DigiflazzClient::class)->balance()['deposit']);

        Http::assertSent(fn ($r) => $r->method() === 'POST'
            && $r['cmd'] === 'deposit'
            && $r['username'] === self::USER
            && $r['sign'] === md5(self::USER . self::KEY . 'depo'));
    }

    public function test_price_list_signature_list_and_cache(): void
    {
        Http::fake(['api.digiflazz.com/v1/price-list' => Http::response(['data' => [['buyer_sku_code' => 'X1']]])]);

        $c = app(DigiflazzClient::class);
        $first = $c->priceList();
        $second = $c->priceList();

        $this->assertFalse($first['cached']);
        $this->assertTrue($second['cached']);
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r['cmd'] === 'prepaid' && $r['sign'] === md5(self::USER . self::KEY . 'pricelist'));
    }

    public function test_price_list_enforces_cooldown_after_rc83_without_hammering_upstream(): void
    {
        Http::fake([
            'api.digiflazz.com/v1/price-list' => Http::response([
                'data' => ['rc' => '83', 'message' => 'Limitasi pengecekan pricelist'],
            ], 400),
        ]);

        $client = app(DigiflazzClient::class);

        try {
            $client->priceList();
            $this->fail('Panggilan pertama harus melempar DigiflazzException RC 83');
        } catch (DigiflazzException $e) {
            $this->assertSame('83', $e->rc);
        }

        // Panggilan kedua tidak boleh menembak upstream lagi selama masa cooldown aktif.
        try {
            $client->priceList();
            $this->fail('Panggilan kedua harus tertahan oleh cooldown');
        } catch (DigiflazzException $e) {
            $this->assertStringContainsString('cooldown', strtolower($e->getMessage()));
        }

        Http::assertSentCount(1);
    }

    public function test_rc_error_is_thrown_without_leaking_credentials(): void
    {
        Http::fake(['*' => Http::response(['data' => ['rc' => '41', 'deposit' => 0, 'message' => 'Signature Anda salah']], 400)]);

        try {
            app(DigiflazzClient::class)->balance();
            $this->fail('Harus melempar exception');
        } catch (DigiflazzException $e) {
            $this->assertSame('41', $e->rc);
            $this->assertStringNotContainsString(self::KEY, $e->getMessage());
            $this->assertStringNotContainsString(md5(self::USER . self::KEY . 'depo'), $e->getMessage());
        }
    }

    public function test_production_mode_is_blocked_by_default(): void
    {
        config(['digiflazz.mode' => 'production']);
        Http::fake();

        $this->expectException(DigiflazzException::class);
        try {
            app(DigiflazzClient::class)->balance();
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_rejects_non_digiflazz_or_non_https_base_url(): void
    {
        config(['digiflazz.base_url' => 'http://evil.example.com/v1']);
        Http::fake();

        try {
            app(DigiflazzClient::class)->balance();
            $this->fail('Harus melempar exception');
        } catch (DigiflazzException) {
            Http::assertNothingSent();
        }
    }

    public function test_api_key_is_not_exposed_to_frontend_or_public_files(): void
    {
        $real = (string) env('DIGIFLAZZ_API_KEY');
        $this->assertTrue(str_contains(file_get_contents(base_path('.gitignore')), '.env'));
        foreach (['resources', 'public'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile() && $f->getSize() < 2_000_000 && preg_match('/\.(php|js|css|html|json|txt|map)$/', $f->getFilename())) {
                    $this->assertStringNotContainsString(self::KEY, (string) file_get_contents($f->getPathname()));
                    if (strlen($real) > 10) {
                        $this->assertStringNotContainsString($real, (string) file_get_contents($f->getPathname()), $f->getPathname());
                    }
                }
            }
        }
    }
}
