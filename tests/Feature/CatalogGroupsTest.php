<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Support\CatalogGroups;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pemetaan kategori produk -> filter "Top Up Langsung" (Semua, Game, E-Wallet, Pulsa, Paket Data,
 * Voucher & Layanan). Fixture meniru jenis produk nyata di katalog Digiflazz FAVOR.
 */
class CatalogGroupsTest extends TestCase
{
    use RefreshDatabase;

    /** [nama, kind, kategori provider SKU, filter yang diharapkan] */
    private const CASES = [
        // Game
        ['MOBILE LEGENDS', 'game', ['Games'], ['game']],
        ['FREE FIRE', 'game', ['Games'], ['game']],
        ['Zepeto', 'game', ['Games'], ['game']],
        ['Aniimo', 'game', [], ['game']],                           // kind=game tanpa kategori provider
        ['MEGAXUS', 'prepaid', ['Voucher'], ['game']],              // voucher game (brand terdaftar)
        ['Garena Voucher', 'prepaid', ['Games'], ['game']],         // kategori provider "Games" walau kind=prepaid
        // E-Wallet
        ['DANA', 'prepaid', ['E-Money'], ['e-wallet']],
        ['GO PAY', 'prepaid', ['E-Money'], ['e-wallet']],
        ['OVO', 'prepaid', ['E-Money'], ['e-wallet']],
        ['SHOPEE PAY', 'prepaid', ['E-Money'], ['e-wallet']],
        ['LinkAja Baru', 'prepaid', ['E-Money'], ['e-wallet']],
        ['DANA Lama', 'prepaid', [], ['layanan']],                  // nama tak dikenal & tanpa kategori provider
        ['OVO', 'prepaid', [], ['e-wallet'], 'ovo-legacy'],         // cadangan brand untuk data lama
        // Internet & Pulsa (1 kartu per operator di katalog utama; tab Pulsa vs Paket Data di halaman detail)
        ['TELKOMSEL', 'prepaid', ['Data'], ['internet-pulsa']],
        ['XL', 'prepaid', ['Pulsa', 'Data', 'Aktivasi Voucher'], ['internet-pulsa']],
        ['AXIS', 'prepaid', ['Pulsa', 'Data'], ['internet-pulsa']],
        ['INDOSAT', 'prepaid', ['Masa Aktif', 'Data'], ['internet-pulsa']],
        ['Tri Telpon & SMS', 'prepaid', ['Paket SMS & Telpon'], ['telpon-sms']],
        ['SMARTFREN', 'prepaid', ['Pulsa'], ['internet-pulsa']],
        ['by.U', 'prepaid', [], ['internet-pulsa']],                // cadangan brand (data lama)
        // PLN & Hiburan & Voucher & Layanan
        ['PLN', 'prepaid', ['PLN'], ['pln-streaming']],
        ['Pertamina Gas', 'prepaid', ['Gas'], ['layanan']],
        ['K-VISION dan GOL', 'prepaid', ['TV'], ['layanan']],
        ['Google Play', 'prepaid', ['Voucher'], ['layanan']],       // voucher digital non-game
        ['Netflix', 'prepaid', ['Streaming'], ['pln-streaming']],   // streaming masuk filter PLN & Hiburan
        ['Telegram', 'prepaid', ['Media Sosial'], ['pln-streaming']], // media sosial masuk filter PLN & Hiburan
        ['TRI', 'prepaid', ['Pulsa', 'Data', 'Bundling'], ['internet-pulsa']], // bundling masuk Internet & Pulsa
        ['PDAM', 'prepaid', ['PDAM'], ['layanan']],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['vipayment.enabled' => false, 'vipayment.not_sellable' => []]);
    }

    private function make(string $name, string $kind, array $providerCategories, ?string $slug = null): ServiceCategory
    {
        $c = ServiceCategory::create(['kind' => $kind, 'name' => $name, 'label' => $name, 'slug' => $slug ?? str($name)->slug(), 'is_active' => true, 'sort_order' => 1]);
        $providerCategories = $providerCategories === [] ? [null] : $providerCategories;

        foreach ($providerCategories as $i => $pc) {
            VipService::create(['kind' => $kind, 'provider' => 'digiflazz', 'service_category_id' => $c->id, 'code' => $c->slug . "-{$i}", 'category' => $name, 'provider_category' => $pc,
                'name' => "{$name} {$i}", 'price_basic' => 10000, 'margin_type' => 'percent', 'margin_value' => 10, 'status' => 'available', 'is_active' => true]);
        }

        return $c;
    }

    private function seedCases(): array
    {
        $ids = [];
        foreach (self::CASES as $row) {
            [$name, $kind, $pcs] = $row;
            $ids[$row[4] ?? str($name)->slug()->toString()] = $this->make($name, $kind, $pcs, $row[4] ?? null);
        }

        return $ids;
    }

    public function test_every_category_maps_to_the_right_filter(): void
    {
        $cats = $this->seedCases();
        $assigned = app(CatalogGroups::class)->assign(collect($cats)->values());

        foreach (self::CASES as $row) {
            $key = $row[4] ?? str($row[0])->slug()->toString();
            $got = $assigned[$cats[$key]->id];
            sort($got);
            $expected = $row[3];
            sort($expected);

            $this->assertSame($expected, $got, "{$row[0]} ({$key})");
        }
    }

    public function test_game_ewallet_and_layanan_are_mutually_exclusive_and_nothing_is_unmapped(): void
    {
        $cats = $this->seedCases();
        $assigned = app(CatalogGroups::class)->assign(collect($cats)->values());

        foreach ($assigned as $id => $groups) {
            $this->assertNotEmpty($groups, "kategori #{$id} tidak terpetakan");
            $exclusive = array_intersect($groups, ['game', 'e-wallet', 'layanan']);
            $this->assertLessThanOrEqual(1, count($exclusive), "kategori #{$id} masuk lebih dari satu filter eksklusif: " . implode(',', $groups));
            if ($exclusive !== []) {
                $this->assertCount(1, $groups, "kategori #{$id}: filter eksklusif tidak boleh bercampur pulsa/paket data");
            }
        }
    }

    public function test_storefront_filters_show_exactly_the_mapped_products_and_search_covers_everything(): void
    {
        $cats = $this->seedCases();
        $html = $this->get('/')->assertOk()->getContent();

        // Tombol berurutan sesuai config, hanya yang berisi produk.
        preg_match_all('/data-tgz-tab="([^"]+)"/', $html, $m);
        $this->assertSame(['semua', 'game', 'e-wallet', 'internet-pulsa', 'telpon-sms', 'pln-streaming'], $m[1]);

        // Panel dibaca dari markup: key => daftar slug kartu di dalamnya.
        $panels = [];
        foreach (array_slice(explode('data-tgz-panel="', $html), 1) as $part) {
            $key = strstr($part, '"', true);
            $body = explode('</section>', $part)[0];
            $body = explode('data-tgz-panel="', $body)[0];
            preg_match_all('#href="[^"]*/produk/([a-z0-9\-]+)"#', $body, $links);
            $panels[$key] = $links[1];
        }

        foreach (self::CASES as $row) {
            $slug = $row[4] ?? str($row[0])->slug()->toString();

            $this->assertContains($slug, $panels['semua'], "{$row[0]} harus ada di Semua (dan pencarian)");
            foreach (array_keys(CatalogGroups::filters()) as $key) {
                if ($key === 'semua') {
                    continue;
                }
                in_array($key, $row[3], true)
                    ? $this->assertContains($slug, $panels[$key], "{$row[0]} harus ada di {$key}")
                    : $this->assertNotContains($slug, $panels[$key], "{$row[0]} tidak boleh ada di {$key}");
            }
        }

        // Semua = seluruh kategori, tanpa duplikat.
        $this->assertCount(count($cats), $panels['semua']);
        $this->assertSame($panels['semua'], array_values(array_unique($panels['semua'])));
    }

    public function test_inactive_or_unlisted_products_are_not_mapped_into_filters(): void
    {
        $dana = $this->make('DANA', 'prepaid', ['E-Money']);
        VipService::where('service_category_id', $dana->id)->update(['is_active' => false]);   // tidak ada SKU tersedia
        $this->make('PLN', 'prepaid', ['PLN']);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('/produk/dana"', $html);
        $this->assertStringNotContainsString('data-tgz-tab="e-wallet"', $html);   // filter kosong disembunyikan
        $this->assertStringContainsString('/produk/pln"', $html);
    }

    public function test_provider_category_decides_when_brand_is_unknown_and_game_never_absorbs_services(): void
    {
        $this->make('Voucher Streaming X', 'prepaid', ['Voucher']);
        $this->make('PDAM Kota', 'prepaid', ['PDAM']);
        $this->make('Pertagas', 'prepaid', ['Gas']);

        $cats = ServiceCategory::all();
        $assigned = app(CatalogGroups::class)->assign($cats);

        foreach ($cats as $c) {
            $this->assertSame(['layanan'], $assigned[$c->id], $c->name);
        }
    }
}
