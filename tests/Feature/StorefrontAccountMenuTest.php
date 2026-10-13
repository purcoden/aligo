<?php

namespace Tests\Feature;

use App\Support\DashboardNav;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/**
 * Menu akun/dashboard tidak boleh menautkan halaman yang tidak ada.
 * Dulu "Mutasi Saldo" dan "Affiliate" di navbar mengarah ke 404.
 */
class StorefrontAccountMenuTest extends TestCase
{
    public function test_every_internal_dashboard_nav_link_matches_a_real_get_route(): void
    {
        $items = collect(DashboardNav::items())->where('external', false);

        $this->assertNotEmpty($items);

        foreach ($items as $item) {
            try {
                $route = app('router')->getRoutes()->match(
                    Request::create(parse_url($item['href'], PHP_URL_PATH) ?: '/', 'GET')
                );
            } catch (NotFoundHttpException) {
                $this->fail("Menu '{$item['label']}' menaut ke {$item['href']} yang tidak punya route GET.");
            }

            $this->assertNotNull($route);
        }
    }

    public function test_account_menu_is_a_subset_of_dashboard_nav_and_has_no_dead_entries(): void
    {
        $navHrefs = collect(DashboardNav::items())->pluck('href')->all();
        $account  = DashboardNav::accountMenu();

        $this->assertNotEmpty($account);

        foreach ($account as $entry) {
            $this->assertContains($entry['href'], $navHrefs);
        }

        $hrefs = array_column($account, 'href');
        foreach ($hrefs as $href) {
            $this->assertStringNotContainsString('/mutation', $href);
            $this->assertStringNotContainsString('/affiliate', $href);
        }
    }

    public function test_bottom_bar_keys_exist_in_nav(): void
    {
        $this->assertNotEmpty(DashboardNav::bottom());
        $this->assertCount(count(config('dashboard.bottom')), DashboardNav::bottom());
    }
}
