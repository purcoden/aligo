<?php

namespace Tests\Feature\FlashSale;

use App\Http\Controllers\Store\StorefrontController;
use App\Models\CatalogFilter;
use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Services\FlashSale\FlashSalePricing;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * Flash Sale muncul KONSISTEN di setiap pintu masuk katalog — kartu katalog,
 * "Paling Laris", pencarian, dan halaman produk — dari satu sumber
 * (FlashSalePricing), dan kembali normal begitu syaratnya tidak terpenuhi.
 */
class FlashSaleCatalogTest extends TestCase
{
    use BuildsPaymentFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();
        Cache::flush();

        Schema::create('service_categories', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 16)->default('game');
            $t->string('name')->nullable();
            $t->string('label')->nullable();
            $t->string('publisher')->nullable();
            $t->string('slug')->nullable();
            $t->string('input_type')->nullable();
            $t->unsignedBigInteger('catalog_filter_id')->nullable();
            $t->string('image_path')->nullable();
            $t->string('image_thumb')->nullable();
            $t->unsignedInteger('sort_order')->default(1);
            $t->boolean('is_active')->default(true);
            $t->boolean('is_blocked_from_sale')->default(false);
            $t->timestamps();
        });
        Schema::create('catalog_filters', function (Blueprint $t) {
            $t->id();
            $t->string('key', 64)->unique();
            $t->string('label', 120);
            $t->unsignedInteger('sort_order')->default(1);
            $t->boolean('is_active')->default(true);
            $t->boolean('is_system')->default(false);
            $t->timestamps();
        });
        CatalogFilter::forgetFallbackLabelCache();

        DB::table('vip_services')->delete();
        DB::table('service_categories')->insert([
            ['id' => 1, 'kind' => 'game', 'name' => 'Mobile Legends', 'label' => 'Mobile Legends', 'slug' => 'ml', 'is_active' => 1],
            ['id' => 2, 'kind' => 'game', 'name' => 'Free Fire', 'label' => 'Free Fire', 'slug' => 'ff', 'is_active' => 1],
        ]);
        $this->service(1, 1, '5 Diamonds', 11000);
        $this->service(2, 1, '86 Diamonds', 30000);
        $this->service(3, 2, '70 Diamonds', 10000);
    }

    protected function tearDown(): void
    {
        CatalogFilter::forgetFallbackLabelCache();
        parent::tearDown();
    }

    private function service(int $id, int $categoryId, string $name, int $price): void
    {
        DB::table('vip_services')->insert([
            'id' => $id, 'kind' => 'game', 'service_category_id' => $categoryId, 'code' => 'S' . $id, 'name' => $name,
            'sell_price' => $price, 'price_basic' => (int) ($price * 0.9), 'status' => 'available', 'is_active' => 1,
        ]);
    }

    private function flash(int $serviceId, int $promo, int $original, array $sale = [], array $item = []): FlashSaleItem
    {
        $flashSale = FlashSale::create(array_merge([
            'title' => 'F' . $serviceId, 'is_active' => true, 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(),
        ], $sale));

        return FlashSaleItem::create(array_merge([
            'flash_sale_id' => $flashSale->id, 'vip_service_id' => $serviceId, 'promo_price' => $promo,
            'compare_at_price' => $original, 'quota' => 10, 'sold_offset' => 0, 'sort_order' => 1, 'is_active' => true,
        ], $item));
    }

    /** @return array<int, array<string, mixed>> */
    private function nominalGroupsFor(int $categoryId): array
    {
        $category = ServiceCategory::findOrFail($categoryId);
        $services = $category->services()->listable()->orderBy('sell_price')->get();
        $m = new \ReflectionMethod(StorefrontController::class, 'nominalGroups');
        $m->setAccessible(true);

        return $m->invoke(app(StorefrontController::class), $category, $services, app(FlashSalePricing::class)->itemsFor($services));
    }

    // ---------------- halaman produk ----------------

    public function test_product_page_puts_flash_nominals_in_a_top_group_and_leaves_the_rest_normal(): void
    {
        $this->flash(2, 24000, 32000);

        $groups = $this->nominalGroupsFor(1);

        $this->assertCount(2, $groups);
        $this->assertTrue($groups[0]['flash']);
        $this->assertSame('Flash Sale', $groups[0]['label']);
        $this->assertSame([2], array_column($groups[0]['items'], 'id'));
        $this->assertSame(24000, $groups[0]['items'][0]['price']);
        $this->assertSame(['originalPrice' => 32000, 'remaining' => 10, 'percent' => 25, 'sold' => 0, 'quota' => 10], $groups[0]['items'][0]['flash']);

        // Nominal lain: harga normal, tanpa penanda flash, dan nominal flash tidak digandakan.
        $this->assertSame([1], array_column($groups[1]['items'], 'id'));
        $this->assertSame(11000, $groups[1]['items'][0]['price']);
        $this->assertNull($groups[1]['items'][0]['flash']);
        $this->assertArrayNotHasKey('flash', $groups[1]);
    }

    public function test_product_page_has_no_flash_group_when_nothing_qualifies(): void
    {
        foreach ([
            [['is_active' => false], []],
            [['ends_at' => now()->subMinute(), 'starts_at' => now()->subHour()], []],
            [[], ['is_active' => false]],
            [[], ['quota' => 2, 'sold_offset' => 2]],
            [[], ['promo_price' => 30500, 'compare_at_price' => 35000]], // lebih mahal dari harga jual normal
        ] as $i => [$sale, $item]) {
            DB::table('flash_sale_items')->delete();
            DB::table('flash_sales')->delete();
            $this->flash(2, 24000, 32000, $sale, $item);

            $groups = $this->nominalGroupsFor(1);
            $this->assertCount(1, $groups, "kasus {$i}");
            $this->assertArrayNotHasKey('flash', $groups[0]);
            $this->assertSame([1, 2], array_column($groups[0]['items'], 'id'), "kasus {$i}");
            $this->assertSame([11000, 30000], array_column($groups[0]['items'], 'price'), "kasus {$i}: harga normal");
        }
    }

    public function test_product_page_ignores_flash_for_a_disabled_product(): void
    {
        $this->flash(2, 24000, 32000);
        DB::table('vip_services')->where('id', 2)->update(['is_active' => 0]);

        $groups = $this->nominalGroupsFor(1);

        $this->assertCount(1, $groups);
        $this->assertSame([1], array_column($groups[0]['items'], 'id'));
    }

    // ---------------- kartu katalog & populer ----------------

    public function test_best_flash_item_per_category_is_the_cheapest_valid_one(): void
    {
        $this->flash(1, 9000, 12000);
        $this->flash(2, 24000, 32000);
        $this->flash(3, 7000, 10500, [], ['quota' => 1, 'sold_offset' => 1]); // habis: tidak sah

        $pricing = app(FlashSalePricing::class);
        $best = $pricing->bestByCategory($pricing->homepageItems());

        $this->assertSame([1], $best->keys()->all(), 'kategori 2 tidak punya promo yang sah');
        $this->assertSame(9000, $best[1]->promo_price);
        $this->assertSame(25, $best[1]->discount_percent);
    }

    public function test_catalog_and_popular_cards_show_badge_prices_only_when_a_flash_is_given(): void
    {
        $this->flash(1, 9000, 12000);
        $pricing = app(FlashSalePricing::class);
        $flash = $pricing->bestByCategory($pricing->homepageItems())->get(1);
        $category = ServiceCategory::findOrFail(1);

        foreach (['store.partials.category-card', 'store.partials.popular-card'] as $partial) {
            $with = view($partial, ['category' => $category, 'flash' => $flash])->render();
            $this->assertStringContainsString('-25%', $with, $partial);
            // Katalog tidak menonjolkan Flash Sale: tanpa label/lencana, hanya baris harga kecil.
            $this->assertStringNotContainsString('Flash Sale', $with, $partial);
            $this->assertStringNotContainsString('flash-badge', $with, $partial);
            $this->assertStringNotContainsString('&#9889;', $with, $partial);
            $this->assertStringContainsString('Rp 9.000', $with, $partial);
            $this->assertStringContainsString('<s>Rp 12.000</s>', $with, $partial);

            $without = view($partial, ['category' => $category])->render();
            $this->assertStringNotContainsString('flash', $without, $partial . ': kartu normal tidak berubah');
            $this->assertStringNotContainsString('Rp', $without, $partial);
        }
    }

    /** @return array<int, int> id layanan tambahan yang sah untuk Flash Sale */
    private function extraServices(int $n): array
    {
        $ids = [];
        for ($i = 0; $i < $n; $i++) {
            $id = 100 + $i;
            $this->service($id, 2, "Paket {$id} Diamonds", 20000 + $i * 1000);
            $ids[] = $id;
        }

        return $ids;
    }

    /**
     * SATU PRODUK = SATU KARTU. Server menulis daftar asli tepat sekali (tanpa pengulangan agar
     * "mengisi layar"); salinan teknis untuk animasi dibuat flash-sale.js hanya bila daftar
     * lebih lebar dari area marquee.
     */
    public function test_marquee_renders_each_flash_product_exactly_once(): void
    {
        $ids = $this->extraServices(5);
        $sale = FlashSale::create(['title' => 'F', 'is_active' => true, 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour()]);
        $pricing = app(FlashSalePricing::class);

        foreach ([1, 2, 5] as $count) {
            DB::table('flash_sale_items')->delete();
            foreach (array_slice($ids, 0, $count) as $i => $serviceId) {
                FlashSaleItem::create(['flash_sale_id' => $sale->id, 'vip_service_id' => $serviceId, 'promo_price' => 15000, 'compare_at_price' => 25000,
                    'quota' => 10, 'sold_offset' => 0, 'sort_order' => $i + 1, 'is_active' => true]);
            }

            $items = $pricing->homepageItems(includeSoldOut: true);
            $html = view('store.partials.flash-marquee', ['flashItems' => $items, 'flashMarquee' => $items])->render();

            $this->assertCount($count, $items);
            $this->assertSame($count, substr_count($html, '<li class="flash-card"'), "{$count} produk = {$count} kartu");
            $this->assertSame(1, substr_count($html, 'data-role="flash-half"'), 'hanya satu daftar (tanpa salinan dari server)');
            $this->assertSame(1, substr_count($html, '<ul class="flash-half"'));
            $this->assertStringNotContainsString('aria-hidden="true" inert', $html, 'tidak ada kartu salinan di HTML server');
            $this->assertSame($count, substr_count($html, 'class="pp-nominal-btn__price"'));
            foreach (array_slice($ids, 0, $count) as $serviceId) {
                $this->assertSame(1, substr_count($html, 'Paket ' . $serviceId), "produk {$serviceId} hanya tampil sekali");
            }
        }
    }

    public function test_one_flash_product_is_one_card_even_with_a_sold_out_sibling(): void
    {
        $ids = $this->extraServices(2);
        $sale = FlashSale::create(['title' => 'F', 'is_active' => true, 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour()]);
        FlashSaleItem::create(['flash_sale_id' => $sale->id, 'vip_service_id' => $ids[0], 'promo_price' => 15000, 'compare_at_price' => 25000, 'quota' => 10, 'sold_offset' => 0, 'sort_order' => 1, 'is_active' => true]);
        FlashSaleItem::create(['flash_sale_id' => $sale->id, 'vip_service_id' => $ids[1], 'promo_price' => 15000, 'compare_at_price' => 25000, 'quota' => 3, 'sold_offset' => 3, 'sort_order' => 2, 'is_active' => true]);

        $pricing = app(FlashSalePricing::class);
        $available = $pricing->homepageItems();
        $all = $pricing->homepageItems(includeSoldOut: true);
        $html = view('store.partials.flash-marquee', ['flashItems' => $available, 'flashMarquee' => $all])->render();

        $this->assertSame(2, substr_count($html, '<li class="flash-card"'), 'yang tersedia + yang Habis, masing-masing sekali');
        $this->assertSame(1, substr_count($html, 'is-soldout'));
    }

    public function test_marquee_section_is_not_rendered_without_available_items(): void
    {
        $empty = collect();
        $this->assertSame('', trim(view('store.partials.flash-marquee', ['flashItems' => $empty, 'flashMarquee' => $empty])->render()));
    }

    public function test_marquee_card_uses_the_existing_sold_out_state_when_the_quota_is_used_up(): void
    {
        $this->flash(1, 9000, 12000, [], ['quota' => 5, 'sold_offset' => 5]);
        $this->flash(2, 24000, 32000);
        $pricing = app(FlashSalePricing::class);

        // Beranda memakai himpunan "tersedia" untuk menentukan section & lencana katalog...
        $this->assertSame([2], $pricing->homepageItems()->pluck('vip_service_id')->all());
        // ...dan himpunan lengkap untuk marquee, di mana yang habis tampil berstate "Habis".
        $all = $pricing->homepageItems(includeSoldOut: true);
        $this->assertSame([true, false], $all->sortBy('id')->pluck('is_flash_sold_out')->all());

        $soldOut = $all->firstWhere('vip_service_id', 1);
        $html = view('store.partials.flash-card', ['item' => $soldOut])->render();

        $this->assertStringContainsString('pp-nominal-btn flash-card__link is-soldout', $html);
        $this->assertStringContainsString('aria-disabled="true"', $html);
        $this->assertStringContainsString('pp-nominal-btn__soldout', $html);
        $this->assertStringContainsString('>Habis<', $html);
        $this->assertStringNotContainsString('href=', $html, 'tidak bisa diklik');
        $this->assertStringNotContainsString('pp-nominal-btn__instant', $html);

        // Yang masih tersedia: tautan biasa ke halaman produk, tanpa state habis.
        $open = view('store.partials.flash-card', ['item' => $all->firstWhere('vip_service_id', 2)])->render();
        $this->assertStringContainsString('href=', $open);
        $this->assertStringNotContainsString('is-soldout', $open);

        // Kartu katalog tidak memakai item yang sudah habis.
        $this->assertSame([1], $pricing->bestByCategory($pricing->homepageItems())->keys()->all());
    }

    // ---------------- pencarian ----------------

    public function test_search_adds_the_badge_outside_the_cache_and_drops_it_when_the_promo_ends(): void
    {
        $item = $this->flash(1, 9000, 12000);

        $first = collect($this->getJson('/katalog/cari')->assertOk()->json())->keyBy('slug');
        $this->assertSame(['price' => 9000, 'original' => 12000, 'percent' => 25], $first['ml']['flash']);
        $this->assertNull($first['ff']['flash'], 'kategori tanpa promo tetap normal');

        // Indeks katalog sudah ter-cache; promo berakhir -> lencana langsung hilang.
        $item->flashSale->update(['ends_at' => now()->subMinute()]);
        $this->assertTrue(Cache::has('storefront.search-index'));

        $second = collect($this->getJson('/katalog/cari')->assertOk()->json())->keyBy('slug');
        $this->assertNull($second['ml']['flash']);
        $this->assertSame('Mobile Legends', $second['ml']['name']);
    }
}
