<?php

namespace Tests\Feature;

use App\Services\Assistant\CatalogContext;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\BuildsDashboardFixtures;
use Tests\TestCase;

/**
 * Pencarian produk oleh asisten: nama yang MIRIP tidak boleh dianggap identik. Bila hasil berbeda dari permintaan,
 * hasil tool memuat CATATAN PENCARIAN agar model menjelaskan perbedaannya dan meminta konfirmasi; bila cocok jelas,
 * tidak ada catatan (supaya pelanggan tidak ditanya berlebihan).
 */
class AssistantCatalogMatchTest extends TestCase
{
    use BuildsDashboardFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildDashboardSchema();
        Cache::flush();

        $game = $this->dashFilter('game', 'GAME', 1);
        $voucher = $this->dashFilter('voucher', 'VOUCHER', 2);

        foreach ([
            [1, $game, 'Mobile Legends', 'mobile-legends'],
            [2, $game, 'Mobile Legends Adventure', 'mobile-legends-adventure'],
            [3, $game, 'Free Fire', 'free-fire'],
            [4, $game, 'Genshin Impact', 'genshin-impact'],
            [5, $game, 'Honkai Star Rail', 'honkai-star-rail'],
            [6, $voucher, 'Voucher Roblox', 'voucher-roblox'],
            [7, $game, 'Valorant', 'valorant'],
            [8, $game, 'PUBG Mobile', 'pubg-mobile'],
            [9, $game, 'PUBG Mobile Lite', 'pubg-mobile-lite'],
        ] as [$id, $filter, $name, $slug]) {
            $this->dashCategory($id, $filter, ['label' => $name, 'name' => $name, 'slug' => $slug, 'input_type' => 'game_id']);
            $this->dashService($id, ['name' => '86 Diamonds', 'category' => $name]);
        }

        // Tidak dijual: tidak boleh pernah muncul.
        $this->dashCategory(10, $game, ['label' => 'Roblox Via Login', 'name' => 'Roblox Vilog', 'slug' => 'vilog', 'input_type' => 'game_id']);
        $this->dashService(10, ['category' => 'Roblox']);
    }

    private function lookup(string $q): string
    {
        return app(CatalogContext::class)->lookup($q);
    }

    private function blocks(string $text): array
    {
        preg_match_all('/^Produk: (.+?) \(/m', $text, $m);

        return $m[1];
    }

    public function test_an_exact_name_resolves_to_exactly_that_product_without_dragging_in_lookalikes(): void
    {
        $text = $this->lookup('Mobile Legends');

        $this->assertSame(['Mobile Legends'], $this->blocks($text));
        $this->assertStringNotContainsString('CATATAN PENCARIAN', $text);
        $this->assertStringNotContainsString('Adventure', $text);
    }

    public function test_the_longer_exact_name_wins_over_the_name_it_contains(): void
    {
        $text = $this->lookup('Mobile Legends Adventure');
        $this->assertSame(['Mobile Legends Adventure'], $this->blocks($text));
        $this->assertStringNotContainsString('CATATAN PENCARIAN', $text);

        $this->assertSame(['PUBG Mobile Lite'], $this->blocks($this->lookup('pubg mobile lite 60 uc')));
        $this->assertSame(['PUBG Mobile'], $this->blocks($this->lookup('pubg mobile 60 uc')));
    }

    public function test_abbreviations_and_single_distinctive_words_are_clear_matches(): void
    {
        foreach (['ml' => 'Mobile Legends', 'harga ml 86 diamond' => 'Mobile Legends', 'honkai' => 'Honkai Star Rail', 'valorant 1000 vp' => 'Valorant',
                  'bang valorant 1000 vp brp' => 'Valorant', 'genshin' => 'Genshin Impact'] as $query => $name) {
            $text = $this->lookup($query);
            $this->assertSame([$name], $this->blocks($text), $query);
            $this->assertStringNotContainsString('CATATAN PENCARIAN', $text, $query);
        }
    }

    public function test_extra_distinguishing_words_trigger_a_confirmation_note_instead_of_a_silent_match(): void
    {
        // "Free Fire Max" tidak ada di katalog; "Free Fire" bukan produk yang sama.
        $text = $this->lookup('Free Fire Max');
        $this->assertSame(['Free Fire'], $this->blocks($text));
        $this->assertStringContainsString('CATATAN PENCARIAN', $text);
        $this->assertStringContainsString('Kata "max"', $text);
        $this->assertStringContainsString('minta konfirmasi', $text);
        $this->assertStringContainsString('JANGAN menganggap produk-produk ini identik', $text);
    }

    public function test_a_hidden_product_never_matches_and_the_nearest_sellable_one_is_flagged_as_not_exact(): void
    {
        $text = $this->lookup('Roblox Via Login');

        $this->assertSame(['Voucher Roblox'], $this->blocks($text));
        $this->assertStringContainsString('CATATAN PENCARIAN', $text);
        $this->assertStringContainsString('TIDAK persis', $text);
        $this->assertStringNotContainsStringIgnoringCase('vilog', $text);
        $this->assertStringNotContainsStringIgnoringCase('via login', str_replace('Roblox Via Login', '', $text) . ' ');
    }

    public function test_several_equally_strong_candidates_are_flagged_as_ambiguous(): void
    {
        // "pubg" cocok ke dua produk dengan kekuatan sama: jangan memilihkan salah satu.
        $text = $this->lookup('pubg');

        $this->assertEqualsCanonicalizing(['PUBG Mobile', 'PUBG Mobile Lite'], $this->blocks($text));
        $this->assertStringContainsString('CATATAN PENCARIAN', $text);
        $this->assertStringContainsString('beberapa kandidat yang sama kuat', $text);
    }

    public function test_two_products_named_in_one_question_are_both_returned_without_a_confirmation_note(): void
    {
        $text = $this->lookup('harga genshin impact dan honkai star rail');

        $this->assertEqualsCanonicalizing(['Genshin Impact', 'Honkai Star Rail'], $this->blocks($text));
        $this->assertStringNotContainsString('CATATAN PENCARIAN', $text);
    }

    public function test_a_lookalike_only_survives_when_it_explains_words_the_exact_match_does_not(): void
    {
        // "mobile legends dan roblox": ML cocok persis; Roblox menjelaskan kata "roblox" -> dipertahankan sebagai MIRIP.
        $text = $this->lookup('mobile legends dan roblox');

        $this->assertEqualsCanonicalizing(['Mobile Legends', 'Voucher Roblox'], $this->blocks($text));
        $this->assertStringContainsString('hanya MIRIP namanya', $text);
        $this->assertStringContainsString('Voucher Roblox', $text);
    }

    public function test_unknown_products_are_reported_as_not_found(): void
    {
        foreach (['xyzzy', 'Produk Fiktif 999', ''] as $q) {
            $this->assertSame('Produk tidak ditemukan di katalog aktif ALIGO.', $this->lookup($q), json_encode($q));
        }
    }

    public function test_order_requirements_carry_the_same_confirmation_note(): void
    {
        $text = app(CatalogContext::class)->requirements('Free Fire Max');

        $this->assertStringContainsString('CATATAN PENCARIAN', $text);
        $this->assertStringContainsString('PERSYARATAN PEMESANAN Free Fire', $text);

        $clear = app(CatalogContext::class)->requirements('Free Fire');
        $this->assertStringNotContainsString('CATATAN PENCARIAN', $clear);
    }

    public function test_an_index_cached_before_this_change_still_works(): void
    {
        $this->lookup('Mobile Legends');   // mengisi cache indeks
        $fp  = (new \ReflectionMethod(CatalogContext::class, 'fingerprint'));
        $key = 'assistant.catalog-index.' . $fp->invoke(app(CatalogContext::class));
        $old = array_map(function (array $row) { unset($row['words']); return $row; }, Cache::get($key));
        Cache::put($key, $old, 600);

        $this->assertSame(['Mobile Legends Adventure'], $this->blocks($this->lookup('Mobile Legends Adventure')));
        $this->assertSame(['Mobile Legends'], $this->blocks($this->lookup('Mobile Legends')));
    }

    public function test_common_shorthand_and_spelling_variants_resolve_to_the_full_product(): void
    {
        foreach ([
            'ff' => 'Free Fire', 'freefire' => 'Free Fire', 'mlbb' => 'Mobile Legends', 'valo' => 'Valorant',
            'hsr' => 'Honkai Star Rail', 'gi' => 'Genshin Impact', 'harga 86 diamond ff' => 'Free Fire',
        ] as $q => $expected) {
            $this->assertSame([$expected], $this->blocks($this->lookup($q)), $q);
        }
    }


    public function test_requested_nominal_is_listed_even_when_the_product_has_many_cheaper_ones(): void
    {
        $filter = $this->dashFilter('pulsa', 'PULSA', 3);
        $this->dashCategory(20, $filter, ['label' => 'Telkomsel', 'name' => 'Telkomsel', 'slug' => 'telkomsel', 'kind' => 'prepaid', 'input_type' => null]);
        for ($i = 1; $i <= 60; $i++) {
            $this->dashService(20, ['name' => "Telkomsel Data {$i} GB", 'category' => 'Telkomsel', 'sell_price' => 1000 + $i, 'kind' => 'prepaid', 'meta' => ['joki' => false, 'type' => 'data']]);
        }
        $this->dashService(20, ['name' => 'Telkomsel 10.000', 'category' => 'Telkomsel', 'sell_price' => 12500, 'kind' => 'prepaid', 'meta' => ['joki' => false, 'type' => 'pulsa-reguler']]);

        foreach (['pulsa telkomsel 10000', 'tsel 10k', 'harga pulsa tsel 10rb'] as $q) {
            $text = $this->lookup($q);
            $this->assertStringContainsString('Rp12.500', $text, $q);
            $this->assertStringContainsString('nominal yang cocok', $text, $q);
            $this->assertStringNotContainsString('Data 1 GB', $text, $q);
        }
    }

    public function test_newly_activated_product_is_recognised_immediately_and_deactivated_one_disappears(): void
    {
        $this->assertSame('Produk tidak ditemukan di katalog aktif ALIGO.', $this->lookup('Sausage Man'));   // mengisi cache indeks

        // Admin mengaktifkan produk baru: langsung dikenali, tanpa menunggu TTL cache.
        $this->dashCategory(30, \App\Models\CatalogFilter::query()->first(), ['label' => 'Sausage Man', 'name' => 'Sausage Man', 'slug' => 'sausage-man']);
        $this->dashService(30, ['name' => '100 Candy', 'category' => 'Sausage Man', 'sell_price' => 15000]);
        $this->assertSame(['Sausage Man'], $this->blocks($this->lookup('harga sausage man')));

        // Admin menonaktifkan produk: langsung hilang.
        \App\Models\ServiceCategory::query()->where('id', 30)->update(['is_active' => false]);
        $this->assertSame('Produk tidak ditemukan di katalog aktif ALIGO.', $this->lookup('Sausage Man'));
    }

    public function test_lookup_gives_a_few_options_status_and_the_product_page_instead_of_the_full_price_list(): void
    {
        $this->dashCategory(31, \App\Models\CatalogFilter::query()->first(), ['label' => 'Game Besar', 'name' => 'Game Besar', 'slug' => 'game-besar']);
        for ($i = 1; $i <= 30; $i++) {
            $this->dashService(31, ['name' => "{$i}00 Koin", 'category' => 'Game Besar', 'sell_price' => 1000 * $i, 'status' => $i > 28 ? 'empty' : 'available']);
        }

        $text = $this->lookup('Game Besar');

        $this->assertSame(8, substr_count($text, "
- "));                       // hanya beberapa pilihan, bukan 30 nominal
        $this->assertStringContainsString('Status: 28 dari 30 nominal tersedia, sisanya stok habis/gangguan', $text);
        $this->assertStringContainsString(route('storefront.product', ['category' => 'game-besar']), $text);
        $this->assertStringContainsString('arahkan ke halaman produk', $text);
    }

    public function test_status_says_when_every_nominal_is_empty(): void
    {
        $this->dashCategory(32, \App\Models\CatalogFilter::query()->first(), ['label' => 'Game Kosong', 'name' => 'Game Kosong', 'slug' => 'game-kosong']);
        $this->dashService(32, ['name' => '10 Koin', 'category' => 'Game Kosong', 'status' => 'empty']);

        $text = $this->lookup('Game Kosong');

        $this->assertStringContainsString('SEMUA 1 nominal sedang kosong/gangguan', $text);
        $this->assertStringContainsString('STOK HABIS', $text);
    }
}
