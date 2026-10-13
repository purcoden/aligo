<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Tests\Concerns\BuildsDashboardFixtures;
use Tests\TestCase;

/**
 * Markup aksesibel dashboard pelanggan: landmark, label, id unik, tanpa
 * inline handler/skrip (CSP script-src 'self'), dan atribut ARIA yang konsisten.
 */
class CustomerDashboardAccessibilityTest extends TestCase
{
    use BuildsDashboardFixtures;

    /** @var array<string, string> */
    private array $pages = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildDashboardSchema();

        $game = $this->dashFilter('game', 'GAME', 1);
        $this->dashCategory(1, $game, ['label' => 'Game A', 'slug' => 'game-a']);
        $this->dashCategory(2, $game, ['label' => 'Game B', 'slug' => 'game-b']);
        $this->dashService(1, ['sell_price' => 22500]);
        $this->dashService(2, ['sell_price' => 15000]);

        $me = $this->dashCustomer();
        $this->actingAs($me, 'customer');
        $this->dashTrx($me, 'ALGA11Y00001');
        $this->dashArticle('panduan-1', 'Panduan');

        foreach ([
            'home'    => '/dashboard',
            'history' => '/dashboard/history',
            'report'  => '/dashboard/report',
            'profile' => '/dashboard/profile',
            'catalog' => '/dashboard/order/game',
            'form'    => '/dashboard/order/game/game-a',
        ] as $name => $url) {
            $this->pages[$name] = $this->get($url)->assertOk()->getContent();
        }
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    // -------------------------------------------------------------- B.1 Layout

    public function test_every_dashboard_page_has_skip_link_single_main_and_single_h1(): void
    {
        foreach ($this->pages as $name => $html) {
            $x = $this->xpath($html);

            $this->assertSame(1, $x->query('//main')->length, "{$name}: harus satu <main>");
            $this->assertSame(1, $x->query('//main[@id="dash-main"]')->length, "{$name}: <main id=dash-main>");
            $this->assertSame(1, $x->query('//a[@href="#dash-main"]')->length, "{$name}: satu skip-link");
            $this->assertSame(1, $x->query('//h1')->length, "{$name}: tepat satu h1");
        }
    }

    public function test_only_one_skip_link_text_exists(): void
    {
        foreach ($this->pages as $name => $html) {
            $this->assertSame(1, substr_count($html, 'Lewati ke konten'), $name);
        }
    }

    public function test_navigation_landmarks_are_labelled_and_unique(): void
    {
        foreach ($this->pages as $name => $html) {
            $x = $this->xpath($html);

            $labels = [];
            foreach ($x->query('//nav') as $nav) {
                $label = $nav->getAttribute('aria-label');
                $this->assertNotSame('', $label, "{$name}: <nav> tanpa aria-label");
                $labels[] = $label;
            }

            $this->assertSame(count($labels), count(array_unique($labels)), "{$name}: aria-label nav harus unik (" . implode(' | ', $labels) . ')');

            // Sidebar, drawer, dan bottom bar ada.
            $this->assertContains('Menu dashboard', $labels, $name);
            $this->assertContains('Menu dashboard (mobile)', $labels, $name);
            $this->assertContains('Navigasi cepat dashboard', $labels, $name);
        }
    }

    public function test_aria_current_page_marks_only_active_items(): void
    {
        $expected = [
            'home'    => '/dashboard',
            'history' => '/dashboard/history',
            'report'  => '/dashboard/report',
            'profile' => '/dashboard/profile',
            'catalog' => '/dashboard/order',
            'form'    => '/dashboard/order',
        ];

        foreach ($this->pages as $name => $html) {
            $x = $this->xpath($html);

            // Dalam nav sidebar/drawer/bottom bar: tiap item aktif muncul di ketiganya, item lain tidak.
            foreach (['Menu dashboard', 'Menu dashboard (mobile)', 'Navigasi cepat dashboard'] as $label) {
                $current = $x->query('//nav[@aria-label="' . $label . '"]//a[@aria-current="page"]');
                $this->assertSame(1, $current->length, "{$name}/{$label}: tepat satu aria-current");
                $this->assertStringContainsString($expected[$name], $current->item(0)->getAttribute('href'), "{$name}/{$label}");
            }

            // Tidak ada aria-current="page" yang bukan tautan menu aktif (kecuali breadcrumb halaman).
            foreach ($x->query('//*[@aria-current="page"]') as $node) {
                $inNav = false;
                for ($p = $node; $p !== null; $p = $p->parentNode) {
                    if ($p->nodeName === 'nav') {
                        $inNav = true;
                        break;
                    }
                }
                $this->assertTrue($inNav, "{$name}: aria-current di luar <nav>");
            }
        }
    }

    public function test_drawer_toggle_and_dialog_are_wired_correctly(): void
    {
        foreach ($this->pages as $name => $html) {
            $x = $this->xpath($html);

            $toggle = $x->query('//button[@data-role="mobile-menu-toggle"]');
            $this->assertSame(1, $toggle->length, $name);

            $btn = $toggle->item(0);
            $this->assertSame('false', $btn->getAttribute('aria-expanded'), $name);
            $this->assertNotSame('', $btn->getAttribute('aria-label'), "{$name}: tombol hamburger butuh label");

            $target = $btn->getAttribute('aria-controls');
            $this->assertNotSame('', $target, $name);

            $drawer = $x->query('//*[@id="' . $target . '"]');
            $this->assertSame(1, $drawer->length, "{$name}: aria-controls menunjuk id yang ada");
            $this->assertTrue($drawer->item(0)->hasAttribute('inert'), "{$name}: drawer inert saat tertutup");

            $panel = $x->query('//*[@id="' . $target . '"]//*[@role="dialog"]');
            $this->assertSame(1, $panel->length, $name);
            $this->assertSame('true', $panel->item(0)->getAttribute('aria-modal'), $name);
            $this->assertNotSame('', $panel->item(0)->getAttribute('aria-label'), $name);
        }
    }

    public function test_icon_only_controls_have_accessible_names(): void
    {
        foreach ($this->pages as $name => $html) {
            $x = $this->xpath($html);

            foreach ($x->query('//a|//button') as $el) {
                if ($el->hasAttribute('hidden')) {
                    continue;
                }

                $text = trim(preg_replace('/\s+/', ' ', $el->textContent));
                $named = $text !== '' || $el->getAttribute('aria-label') !== '' || $el->getAttribute('title') !== '';

                // Elemen yang hanya berisi <img alt="..."> juga terhitung bernama.
                if (! $named) {
                    foreach ($el->getElementsByTagName('img') as $img) {
                        if ($img->getAttribute('alt') !== '') {
                            $named = true;
                        }
                    }
                }

                $this->assertTrue($named, "{$name}: <{$el->nodeName}> tanpa nama aksesibel: " . substr($html, 0, 0) . $el->getAttribute('class'));
            }
        }
    }

    // ------------------------------------------------------------ B.2 Riwayat

    public function test_history_dialog_table_and_icon_buttons_are_accessible(): void
    {
        $html = $this->pages['history'];
        $x = $this->xpath($html);

        $dialog = $x->query('//dialog');
        $this->assertSame(1, $dialog->length);

        $labelledBy = $dialog->item(0)->getAttribute('aria-labelledby');
        $this->assertNotSame('', $labelledBy);
        $this->assertSame(1, $x->query('//*[@id="' . $labelledBy . '"]')->length, 'aria-labelledby menunjuk id yang ada');

        // Tombol tutup dialog punya label teks/aria.
        foreach ($x->query('//dialog//button') as $btn) {
            $this->assertTrue(trim($btn->textContent) !== '' || $btn->getAttribute('aria-label') !== '');
        }

        // Tombol ikon Detail & Salin berlabel.
        foreach ($x->query('//a[@data-role="trx-detail"]') as $a) {
            $this->assertStringStartsWith('Detail pesanan ', $a->getAttribute('aria-label'));
        }
        foreach ($x->query('//button[@data-role="copy-target"]') as $b) {
            $this->assertStringStartsWith('Salin tujuan', $b->getAttribute('aria-label'));
        }

        // Tabel: semua <th> ber-scope.
        $ths = $x->query('//table[contains(@class,"ag-table")]//th');
        $this->assertGreaterThan(0, $ths->length);
        foreach ($ths as $th) {
            $this->assertNotSame('', $th->getAttribute('scope'), 'th tanpa scope: ' . trim($th->textContent));
        }

        // Kotak tujuan baca-saja punya label.
        foreach ($x->query('//input[@readonly]') as $input) {
            $this->assertNotSame('', $input->getAttribute('aria-label'));
        }

        // Kolom pencarian & filter punya <label>.
        foreach (['fQ', 'fStatus', 'fPay', 'fFrom', 'fTo'] as $id) {
            $this->assertSame(1, $x->query('//label[@for="' . $id . '"]')->length, "label untuk #{$id}");
        }
        $this->assertNotSame('', $x->query('//select[@data-role="history-per-page"]')->item(0)->getAttribute('aria-label'));
    }

    public function test_info_panel_region_is_focusable_and_labelled_and_icons_are_decorative(): void
    {
        $x = $this->xpath($this->pages['home']);

        $region = $x->query('//*[contains(@class,"ag-info__scroll")]');
        $this->assertSame(1, $region->length);
        $this->assertSame('region', $region->item(0)->getAttribute('role'));
        $this->assertSame('0', $region->item(0)->getAttribute('tabindex'));
        $this->assertNotSame('', $region->item(0)->getAttribute('aria-label'));

        // Setiap <svg> ikon dekoratif tersembunyi dari pembaca layar.
        foreach ($x->query('//svg') as $svg) {
            $hidden = $svg->getAttribute('aria-hidden') === 'true'
                || $x->query('ancestor::*[@aria-hidden="true"]', $svg)->length > 0;

            $this->assertTrue($hidden, 'svg ikon harus aria-hidden (atau berada di dalam elemen aria-hidden): ' . $svg->getAttribute('class'));
        }

        // Pil badge membawa teks (bukan hanya warna).
        foreach ($x->query('//*[contains(@class,"ag-pill")]') as $pill) {
            $this->assertNotSame('', trim($pill->textContent));
        }

        // aside panel dilabeli oleh judulnya.
        $aside = $x->query('//aside[@aria-labelledby="dash-info-title"]');
        $this->assertSame(1, $aside->length);
        $this->assertSame(1, $x->query('//*[@id="dash-info-title"]')->length);
    }

    // ------------------------------------------------- B.3 id, img, handler, skrip

    public function test_no_duplicate_ids_on_any_dashboard_page(): void
    {
        foreach ($this->pages as $name => $html) {
            $x = $this->xpath($html);

            $seen = [];
            foreach ($x->query('//*[@id]') as $el) {
                $id = $el->getAttribute('id');
                $this->assertArrayNotHasKey($id, $seen, "{$name}: id duplikat '{$id}'");
                $seen[$id] = true;
            }
        }
    }

    public function test_every_img_has_an_alt_attribute(): void
    {
        foreach ($this->pages as $name => $html) {
            $x = $this->xpath($html);

            foreach ($x->query('//img') as $img) {
                $this->assertTrue($img->hasAttribute('alt'), "{$name}: <img> tanpa alt: " . $img->getAttribute('src'));
            }
        }
    }

    public function test_no_inline_event_handlers_or_javascript_urls(): void
    {
        foreach ($this->pages as $name => $html) {
            $x = $this->xpath($html);

            foreach ($x->query('//*') as $el) {
                foreach ($el->attributes as $attr) {
                    $this->assertStringStartsNotWith('on', strtolower($attr->name), "{$name}: handler inline {$attr->name} pada <{$el->nodeName}>");

                    if (in_array(strtolower($attr->name), ['href', 'src', 'action', 'formaction'], true)) {
                        $this->assertDoesNotMatchRegularExpression('/^\s*javascript:/i', $attr->value, "{$name}: javascript: URL");
                    }
                }
            }
        }
    }

    public function test_no_inline_script_code_only_json_data_blocks(): void
    {
        foreach ($this->pages as $name => $html) {
            $x = $this->xpath($html);

            foreach ($x->query('//script') as $script) {
                $type = strtolower($script->getAttribute('type'));

                if ($script->hasAttribute('src')) {
                    $this->assertSame('', trim($script->textContent), "{$name}: <script src> tidak boleh berisi kode");

                    continue;
                }

                // Skrip inline hanya blok data JSON (tidak dieksekusi, aman dari CSP).
                $this->assertTrue(
                    in_array($type, ['application/json', 'application/ld+json'], true),
                    "{$name}: <script> inline berisi kode (type='{$type}')"
                );
            }
        }
    }

    public function test_form_page_has_exactly_one_product_data_json_block(): void
    {
        $html = $this->pages['form'];

        $this->assertSame(1, substr_count($html, 'id="product-data"'));
        $this->assertSame(1, preg_match('#<script type="application/json" id="product-data">\s*(.*?)\s*</script>#s', $html, $m));
        $this->assertIsArray(json_decode($m[1], true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_catalog_search_and_tabs_are_labelled(): void
    {
        $x = $this->xpath($this->pages['catalog']);

        $this->assertSame(1, $x->query('//label[@for="catalogSearch"]')->length);
        $this->assertSame(1, $x->query('//input[@id="catalogSearch"]')->length);
        $this->assertSame(1, $x->query('//nav[@aria-label="Kategori produk"]')->length);
        $this->assertSame(1, $x->query('//nav[@aria-label="Posisi halaman"]')->length);
        $this->assertSame(1, $x->query('//*[@data-role="catalog-empty"][@role="status"]')->length);
    }
}
