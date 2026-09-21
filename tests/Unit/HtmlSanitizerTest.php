<?php

namespace Tests\Unit;

use App\Support\HtmlSanitizer;
use PHPUnit\Framework\TestCase;

class HtmlSanitizerTest extends TestCase
{
    public function test_strips_script_and_event_handlers(): void
    {
        $out = HtmlSanitizer::clean('<p onclick="x()">Halo</p><script>alert(1)</script><img src="a.png" onerror="alert(1)">');

        $this->assertStringNotContainsString('script', $out);
        $this->assertStringNotContainsString('alert', $out);
        $this->assertStringNotContainsString('onerror', $out);
        $this->assertStringNotContainsString('onclick', $out);
        $this->assertStringContainsString('<p>Halo</p>', $out);
    }

    public function test_blocks_dangerous_url_schemes(): void
    {
        $out = HtmlSanitizer::clean('<a href="javascript:alert(1)">x</a><a href=" java&#x09;script:alert(1)">y</a><img src="data:text/html;base64,AAAA">');

        $this->assertStringNotContainsString('javascript', strtolower($out));
        $this->assertStringNotContainsString('data:', $out);
    }

    public function test_keeps_safe_formatting_and_links(): void
    {
        $out = HtmlSanitizer::clean('<h2>Judul</h2><ul><li><strong>a</strong></li></ul><a href="https://aligo.id" target="_blank">l</a>');

        $this->assertStringContainsString('<h2>Judul</h2>', $out);
        $this->assertStringContainsString('<strong>a</strong>', $out);
        $this->assertStringContainsString('href="https://aligo.id"', $out);
        $this->assertStringContainsString('noopener', $out);
    }

    public function test_drops_iframe_and_svg_with_content_and_unwraps_unknown_tags(): void
    {
        $out = HtmlSanitizer::clean('<iframe src="https://evil"></iframe><svg onload="x()"><circle/></svg><font color="red">teks</font>');

        $this->assertStringNotContainsString('iframe', $out);
        $this->assertStringNotContainsString('svg', $out);
        $this->assertStringContainsString('teks', $out);
        $this->assertStringNotContainsString('<font', $out);
    }

    public function test_empty_input(): void
    {
        $this->assertSame('', HtmlSanitizer::clean(null));
        $this->assertSame('', HtmlSanitizer::clean('   '));
    }
}
