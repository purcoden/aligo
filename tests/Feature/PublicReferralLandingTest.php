<?php

namespace Tests\Feature;

use App\Models\AffiliateSetting;
use App\Models\Customer;
use App\Services\Affiliate\AffiliateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicReferralLandingTest extends TestCase
{
    use RefreshDatabase;

    private function makeCustomer(array $overrides = []): Customer
    {
        $customer = Customer::create(array_merge([
            'name' => 'Raka Pratama',
            'username' => 'raka'.uniqid(),
            'email' => 'raka'.uniqid().'@gmail.com',
            'phone' => '62815'.random_int(10000000, 99999999),
            'password' => 'Password123!',
            'is_active' => true,
        ], $overrides));

        $customer->forceFill(['email_verified_at' => now()])->save();

        return $customer;
    }

    public function test_footer_replaces_kemitraan_reseller_with_program_referral_aligo(): void
    {
        $res = $this->get(route('storefront.home'));

        $res->assertOk();
        $res->assertDontSee('Kemitraan &amp; Reseller', false);
        $res->assertDontSee('Kemitraan & Reseller');
        $res->assertSee('Program Referral ALIGO');
        $res->assertSee(route('storefront.referral'), false);
    }

    public function test_guest_sees_public_referral_page_with_dynamic_settings_and_auth_cta(): void
    {
        $settings = AffiliateSetting::current();
        $settings->forceFill([
            'commission_percent' => 17.5,
            'min_margin_rupiah' => 350,
            'clearance_hours' => 36,
            'min_withdrawal_rupiah' => 40000,
            'attribution_days' => 45,
        ])->save();

        $res = $this->get(route('storefront.referral'));

        $res->assertOk();
        $res->assertSee('Bagikan Link ALIGO, Dapatkan', false);
        $res->assertSee('17,5%');
        $res->assertSee('Rp350');
        $res->assertSee('36 Jam');
        $res->assertSee('Rp40.000');
        $res->assertSee('45 Hari');
        $res->assertSee('Gabung Program Referral');
        $res->assertSee(route('storefront.login', ['from' => 'referral']), false);
        $res->assertSee(route('storefront.register', ['from' => 'referral']), false);

        // Mengikuti CTA login?from=referral menyimpan url.intended -> /dashboard/affiliate
        $this->get(route('storefront.login', ['from' => 'referral']))
            ->assertOk()
            ->assertSessionHas('url.intended', route('storefront.dashboard.affiliate'));

        $this->get(route('storefront.register', ['from' => 'referral']))
            ->assertOk()
            ->assertSessionHas('url.intended', route('storefront.dashboard.affiliate'));
    }

    public function test_logged_in_customer_not_yet_affiliate_gets_join_cta_to_dashboard_affiliate(): void
    {
        $customer = $this->makeCustomer();

        $res = $this->actingAs($customer, 'customer')
            ->get(route('storefront.referral'));

        $res->assertOk();
        $res->assertSee('Gabung Program Referral');
        $res->assertSee('Mulai Jadi Affiliate ALIGO');
        $res->assertSee(route('storefront.dashboard.affiliate'), false);
        $res->assertDontSee('Daftar Akun ALIGO');
    }

    public function test_logged_in_affiliate_gets_dashboard_affiliate_cta_and_status(): void
    {
        $customer = $this->makeCustomer();
        app(AffiliateService::class)->join($customer, true);

        $res = $this->actingAs($customer, 'customer')
            ->get(route('storefront.referral'));

        $res->assertOk();
        $res->assertSee('Buka Dashboard Affiliate');
        $res->assertSee('ACTIVE');
        $res->assertSee(route('storefront.dashboard.affiliate'), false);
    }

    public function test_commission_simulator_exposes_exact_dynamic_backend_config_and_disclaimer(): void
    {
        $settings = AffiliateSetting::current();
        $settings->forceFill([
            'commission_percent' => 15.0,
            'min_margin_rupiah' => 500,
            'clearance_hours' => 48,
            'min_withdrawal_rupiah' => 30000,
        ])->save();

        $res = $this->get(route('storefront.referral'));

        $res->assertOk();
        $res->assertSee('id="aligoRefSimulator"', false);
        $res->assertSee('data-commission-percent="15"', false);
        $res->assertSee('data-min-margin="500"', false);
        $res->assertSee('data-clearance-hours="48"', false);
        $res->assertSee('data-min-withdrawal="30000"', false);
        $res->assertSee('Target Harian');
        $res->assertSee('Target Bulanan');
        $res->assertSee('Berapa total transaksi referral berhasil yang ditargetkan selama satu bulan?');
        $res->assertSee('Contoh Perbedaan Mode');
        $res->assertSee('Estimasi melewati minimum penarikan');
        $res->assertSee('Komisi aktual tetap melalui clearance 48 jam');
        $res->assertDontSee('Siap cair');
        $res->assertSee('Simulasi ini hanya perkiraan berdasarkan asumsi yang dimasukkan. Komisi aktual bergantung pada transaksi yang memenuhi ketentuan program, margin aktual, dan konfigurasi ALIGO. Hasil simulasi bukan jaminan pendapatan.');
    }

    public function test_revamped_legal_pages_render_for_guest_and_logged_in_customer_with_dynamic_affiliate_config(): void
    {
        $settings = AffiliateSetting::current();
        $settings->forceFill([
            'commission_percent' => 18.0,
            'min_margin_rupiah' => 250,
            'clearance_hours' => 24,
            'min_withdrawal_rupiah' => 25000,
            'attribution_days' => 30,
        ])->save();

        $customer = $this->makeCustomer();

        foreach ([
            route('storefront.privacy') => ['Data Referral dan Affiliate', 'Penggunaan Layanan Pihak Ketiga', 'aligo_ref', '30 hari'],
            route('storefront.terms') => ['Program Referral / Affiliate ALIGO', '18%', 'Rp250', 'Rp25.000', 'ACTIVE', 'SUSPENDED', 'DISABLED'],
            route('storefront.refund') => ['Ruang Lingkup Kebijakan Refund', 'tidak menyediakan fitur refund otomatis secara mandiri', 'Pembayaran Ganda'],
        ] as $url => $expectedTexts) {
            $guestRes = $this->get($url);
            $guestRes->assertOk();
            foreach ($expectedTexts as $text) {
                $guestRes->assertSee($text);
            }
            // Nama supplier/gateway internal tidak boleh bocor di halaman legal publik.
            $guestRes->assertDontSee('Duitku');
            $guestRes->assertDontSee('Digiflazz');

            $authRes = $this->actingAs($customer, 'customer')->get($url);
            $authRes->assertOk();
        }
    }
}
