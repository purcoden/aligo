<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCspHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_csp_uses_nonce_without_unsafe_inline_in_script_src(): void
    {
        config([
            'security.csp_enforce' => true,
            'security.csp_report_only' => false,
        ]);

        $response = $this->get('/admin/login');
        $response->assertOk();

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/script-src[^;]*'nonce-[^']+'/", $csp);
        $this->assertDoesNotMatchRegularExpression("/script-src[^;]*'unsafe-inline'/", $csp);

        $html = (string) $response->getContent();
        $this->assertDoesNotMatchRegularExpression('/\s+on[a-z]+\s*=\s*["\']/i', $html);
        $this->assertDoesNotMatchRegularExpression('/href\s*=\s*["\']\s*javascript:/i', $html);
    }

    public function test_admin_dashboard_renders_without_inline_handlers_or_unnonced_scripts(): void
    {
        config([
            'security.csp_enforce' => true,
            'security.csp_report_only' => false,
        ]);

        $user = User::factory()->create();

        $response = $this->actingAs($user, 'web')->get('/admin/dashboard');
        $response->assertOk();

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/script-src[^;]*'nonce-[^']+'/", $csp);
        $this->assertDoesNotMatchRegularExpression("/script-src[^;]*'unsafe-inline'/", $csp);

        $html = (string) $response->getContent();
        $this->assertDoesNotMatchRegularExpression('/\s+on[a-z]+\s*=\s*["\']/i', $html);
        $this->assertDoesNotMatchRegularExpression('/href\s*=\s*["\']\s*javascript:/i', $html);

        preg_match_all('/<script\b([^>]*)>/i', $html, $matches, PREG_SET_ORDER);
        foreach ($matches as $m) {
            $attrs = $m[1];
            if (stripos($attrs, 'src=') !== false || stripos($attrs, 'application/json') !== false || stripos($attrs, 'application/ld+json') !== false) {
                continue;
            }
            $this->assertStringContainsString('nonce=', $attrs, 'Found inline <script> without nonce in /admin/dashboard');
        }
    }
}
