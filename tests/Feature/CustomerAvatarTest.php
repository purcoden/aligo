<?php

namespace Tests\Feature;

use App\Models\Customer;
use Illuminate\Support\Facades\Blade;
use Tests\Concerns\BuildsDashboardFixtures;
use Tests\TestCase;

/**
 * Avatar profil = maskot "Alibot" (menggantikan huruf depan username); logo ALIGO
 * hilang dari area dashboard tetapi TIDAK berubah di storefront publik.
 */
class CustomerAvatarTest extends TestCase
{
    use BuildsDashboardFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildDashboardSchema();
    }

    private function render(Customer $c, string $size = 'md'): string
    {
        return Blade::render('<x-ag-avatar :customer="$c" :size="$size" />', ['c' => $c, 'size' => $size]);
    }

    public function test_variant_is_deterministic_from_the_account_id_and_always_in_range(): void
    {
        $variants = (int) config('dashboard.avatar.variants');
        $this->assertSame(8, $variants);

        foreach ([1, 2, 7, 8, 9, 15, 16, 1234] as $id) {
            $c = new Customer(['name' => 'Budi']);
            $c->id = $id;

            $html = $this->render($c);
            $this->assertStringContainsString('#alibot-' . ($id % $variants), $html);
            $this->assertSame($html, $this->render($c), 'sama untuk akun yang sama');
        }
    }

    public function test_sprite_contains_every_variant_and_is_a_valid_svg(): void
    {
        $path = public_path('assets/images/avatars/alibot.svg');
        $this->assertFileExists($path);

        $svg = file_get_contents($path);
        $xml = simplexml_load_string($svg);
        $this->assertNotFalse($xml, 'sprite harus XML/SVG valid');

        for ($i = 0; $i < (int) config('dashboard.avatar.variants'); $i++) {
            $this->assertStringContainsString('<symbol id="alibot-' . $i . '"', $svg);
        }

        // Aset original: tanpa teks/atribusi merek lain, ringan (< 20 KB), tanpa skrip.
        $this->assertLessThan(20000, strlen($svg));
        $this->assertStringNotContainsString('<script', $svg);
        $this->assertStringNotContainsString('<image', $svg);
    }

    public function test_initial_fallback_sits_under_the_art_and_is_decorative(): void
    {
        $c = new Customer(['name' => 'achmad']);
        $c->id = 3;

        $html = $this->render($c, 'xl');

        $this->assertStringContainsString('ag-avatar ag-avatar--mascot ag-avatar--xl', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html);
        $this->assertMatchesRegularExpression('#ag-avatar__initial">A</span>\s*<svg class="ag-avatar__art"#', $html);
    }

    public function test_dashboard_area_has_no_aligo_logo_but_shows_the_mascot_avatar(): void
    {
        $me = $this->dashCustomer();
        $this->actingAs($me, 'customer');

        foreach (['/dashboard', '/dashboard/history', '/dashboard/profile', '/dashboard/report'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();

            $this->assertStringNotContainsString('assets/images/general/logo.webp', $html, $path);
            $this->assertStringNotContainsString('ag-dash__brand', $html);
            $this->assertStringNotContainsString('ag-dash__top-brand', $html);
            $this->assertStringContainsString('ag-avatar--mascot', $html);
            $this->assertStringContainsString('assets/css/avatar.css', $html);
            $this->assertStringContainsString('#alibot-' . ($me->id % 8), $html);
        }
    }

    public function test_public_storefront_keeps_its_logo_and_only_logged_in_users_get_the_avatar(): void
    {
        $guest = $this->get('/calculator/winrate')->assertOk()->getContent();
        $this->assertStringContainsString('assets/images/general/logo.webp', $guest);
        $this->assertStringNotContainsString('avatar.css', $guest);
        $this->assertStringNotContainsString('ag-avatar', $guest);

        $this->actingAs($this->dashCustomer(), 'customer');
        $member = $this->get('/calculator/winrate')->assertOk()->getContent();
        $this->assertStringContainsString('assets/images/general/logo.webp', $member);
        $this->assertStringContainsString('assets/css/avatar.css', $member);
        $this->assertStringContainsString('ag-avatar--mascot', $member);
    }
}
