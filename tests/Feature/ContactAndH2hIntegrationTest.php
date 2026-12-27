<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\VipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactAndH2hIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_contact_page_renders_all_nine_types_and_official_whatsapp_config(): void
    {
        $response = $this->get('/kontak')->assertOk();

        $expectedOptions = [
            'Pengaduan Pelayanan Chat',
            'Masalah Akun',
            'Masalah Transaksi',
            'Daftar Reseller',
            'Pembuatan Website',
            'Penawaran Kerjasama',
            'Masalah Aplikasi Mobile',
            'Masalah Integrasi API',
            'Kemitraan H2H (ALIGO)',
        ];

        foreach ($expectedOptions as $label) {
            $response->assertSee($label);
        }

        $response->assertSee(config('storefront.whatsapp.number'));
        $response->assertSee('Kirim via WhatsApp');
        $response->assertSee('Jam Operasional:');
        $response->assertSee('Estimasi Respons:');
        $response->assertDontSee('ag-contact-grid');
        $response->assertDontSee('product-help-card');
        $response->assertSee('aligo-contact-form.js');
        $response->assertSee('aligo-contact-form.css');
    }

    public function test_contact_page_auto_selects_kemitraan_h2h_from_query_param(): void
    {
        $response = $this->get('/kontak?tipe=kemitraan-h2h')->assertOk();
        $response->assertSee('<option value="kemitraan-h2h" selected>Kemitraan H2H (ALIGO)</option>', false);
    }

    public function test_h2h_registration_ctas_open_development_modal_instead_of_contact_page(): void
    {
        $cat = ServiceCategory::create([
            'kind' => VipService::KIND_GAME,
            'name' => 'MOBILE LEGENDS',
            'label' => 'MOBILE LEGENDS',
            'slug' => 'mobile-legends',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        VipService::create([
            'kind' => VipService::KIND_GAME,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $cat->id,
            'code' => 'ml_86',
            'category' => 'MOBILE LEGENDS',
            'provider_category' => 'Games',
            'name' => 'Mobile Legends 86 Diamonds',
            'price_basic' => 22000,
            'margin_type' => 'flat',
            'margin_value' => 800,
            'sell_price' => 22800,
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
        ]);

        $contactH2hHref = route('storefront.contact', ['tipe' => 'kemitraan-h2h']);
        $html = $this->get('/h2h')->assertOk()->getContent();

        // 3 CTA pendaftaran (Daftar H2H, Bergabung Sekarang!, Daftar Sekarang) membuka modal informatif
        $this->assertSame(3, substr_count($html, 'data-h2h-reg-modal-open aria-haspopup="dialog"'));
        // Tidak mengarah ke /kontak?tipe=kemitraan-h2h maupun wa.me
        $this->assertStringNotContainsString($contactH2hHref, $html);
        $this->assertStringNotContainsString('wa.me', $html);
        // Tombol Hubungi Kami tetap mengarah ke halaman kontak
        $this->assertStringContainsString(route('storefront.contact'), $html);
    }
}
