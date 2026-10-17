<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Garis pemisah di atas "Legalitas & Informasi Usaha" harus hilang di sumber DAN di bundle produksi
 * (public/assets/dist/storefront.min.css yang dimuat layout), bukan hanya di storefront.css.
 */
class FooterBizLegalDividerTest extends TestCase
{
    public function test_bizlegal_has_no_top_border_in_source_or_production_bundle(): void
    {
        $source = (string) file_get_contents(public_path('assets/css/storefront.css'));
        $this->assertSame(1, preg_match('/\.ag-bizlegal\s*\{([^}]*)\}/', $source, $m));
        $this->assertStringNotContainsString('border', $m[1]);
        $this->assertStringContainsString('padding-top', $m[1]);   // jarak dipertahankan

        $bundle = (string) file_get_contents(public_path('assets/dist/storefront.min.css'));
        $this->assertSame(1, preg_match('/\.ag-bizlegal\{([^}]*)\}/', $bundle, $b));
        $this->assertStringNotContainsString('border', $b[1]);
        $this->assertStringContainsString('padding-top:22px', $b[1]);

        $this->assertDoesNotMatchRegularExpression('/\.ag-bizlegal[^{]*::?(before|after)/', $source);
    }
}
