<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class FooterWaveTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
    }

    public function test_footer_renders_inline_svg_wave_with_curved_path(): void
    {
        $html = file_get_contents($this->root.'/resources/views/store/partials/footer.blade.php');

        $this->assertMatchesRegularExpression('/<svg class="ag-footer__wave"[^>]*viewBox="0 130 1440 270"[^>]*aria-hidden="true"/', $html);
        $this->assertMatchesRegularExpression('/<svg class="ag-footer__wave".*<path d="M 0,400 (?:C [\d. ,]+){10,}Z"\/>/s', $html);
        // Wave adalah elemen pertama di dalam footer, sebelum konten.
        $this->assertLessThan(strpos($html, 'ag-shell'), strpos($html, 'ag-footer__wave'));
    }

    public function test_wave_uses_footer_theme_color_and_is_responsive(): void
    {
        $css = file_get_contents($this->root.'/public/assets/css/aligo-ui.css');

        $this->assertMatchesRegularExpression('/\.ag-footer__wave path\s*\{\s*fill:\s*var\(--ag-bg-soft\)/', $css);
        $this->assertMatchesRegularExpression('/--ag-wave-h:\s*clamp\(/', $css);
        $this->assertMatchesRegularExpression('/\.ag-footer__wave\s*\{[^}]*pointer-events:\s*none/s', $css);
        $this->assertStringNotContainsString('border-top: 1px solid var(--ag-line);'."\n  background: var(--ag-bg-soft);\n}\n\n.ag-footer__top", str_replace("\r\n", "\n", $css));
    }

    public function test_footer_ends_clean_without_strip_below_it(): void
    {
        $css = str_replace("
", "
", file_get_contents($this->root.'/public/assets/css/aligo-ui.css'));

        // Margin default <body> 8px menyisakan strip di sekeliling footer.
        $this->assertMatchesRegularExpression('/body\.ag-body\s*\{[^}]*margin:\s*0;/', $css);
        // Halaman pendek: kanvas di luar body berwarna footer.
        $this->assertMatchesRegularExpression('/html:has\(> body\.ag-body\)\s*\{\s*background:\s*var\(--ag-bg-soft\)/', $css);
        // Mobile: footer menutup area padding-bottom body (setinggi bottom bar).
        $this->assertMatchesRegularExpression('/@media \(max-width: 767px\)\s*\{[^{}]*\.ag-footer\s*\{[^}]*margin-bottom:\s*calc\(-1 \* \(var\(--ag-bottombar\)/s', $css);
    }

    public function test_wave_has_breathing_room_above_it(): void
    {
        $css = file_get_contents($this->root.'/public/assets/css/aligo-ui.css');

        $this->assertMatchesRegularExpression('/--ag-wave-gap:\s*clamp\(/', $css);
        $this->assertMatchesRegularExpression('/margin-top:\s*calc\(var\(--ag-wave-h\) - 34px \+ var\(--ag-wave-gap\)\)/', $css);
    }
}
