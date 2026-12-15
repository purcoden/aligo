<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicTunnelGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_is_hidden_from_cloudflare_requests_in_local_env(): void
    {
        $this->app['env'] = 'local';

        $this->get('/admin/login', ['CF-Connecting-IP' => '203.0.113.9', 'CF-Ray' => 'abc'])->assertNotFound();
        $this->get('/admin', ['CF-Ray' => 'abc'])->assertNotFound();
    }

    public function test_admin_still_works_locally_and_storefront_is_public_via_cloudflare(): void
    {
        $this->app['env'] = 'local';

        $this->get('/admin/login')->assertOk();                                           // akses langsung (tanpa header Cloudflare)
        $this->get('/', ['CF-Connecting-IP' => '203.0.113.9'])->assertOk();           // storefront tetap publik
    }

    public function test_guard_does_not_apply_in_production_or_when_explicitly_allowed(): void
    {
        $this->app['env'] = 'production';
        $this->get('/admin/login', ['CF-Connecting-IP' => '203.0.113.9'])->assertOk();

        $this->app['env'] = 'local';
        config(['security.allow_public_admin' => true]);
        $this->get('/admin/login', ['CF-Connecting-IP' => '203.0.113.9'])->assertOk();
    }
}
