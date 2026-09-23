<?php

namespace Tests\Unit;

use App\Support\ServiceLabel;
use Tests\TestCase;

class ServiceLabelIconHtmlTest extends TestCase
{
    public function test_icon_html_uses_configured_aligo_icon_only(): void
    {
        config(['storefront.icons' => ['bolt' => '<path d="M1 1"/>']]);

        $html = ServiceLabel::iconHtml('bolt', 'pp-nominal-btn__instant-icon');

        $this->assertStringContainsString('class="pp-nominal-btn__instant-icon"', $html);
        $this->assertStringContainsString('<path d="M1 1"/>', $html);
        $this->assertSame('', ServiceLabel::iconHtml('tidak-ada'));
    }

    public function test_real_bolt_icon_exists_in_storefront_config(): void
    {
        $this->assertStringContainsString('<path', ServiceLabel::iconHtml('bolt'));
    }
}
