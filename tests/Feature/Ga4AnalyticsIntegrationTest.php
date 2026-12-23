<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Ga4AnalyticsIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_ga4_script_is_not_rendered_in_non_production_by_default(): void
    {
        config(['storefront.ga4_enabled' => null, 'storefront.ga4_measurement_id' => 'G-VDRQRQF7R3']);

        $response = $this->get('/');
        $response->assertOk();
        $response->assertDontSee('googletagmanager.com/gtag/js', false);
    }

    public function test_ga4_script_renders_once_with_privacy_flags_and_csp_when_enabled(): void
    {
        config(['storefront.ga4_enabled' => true, 'storefront.ga4_measurement_id' => 'G-VDRQRQF7R3']);

        $response = $this->get('/');
        $response->assertOk();

        $html = $response->getContent();
        $this->assertSame(1, substr_count($html, 'https://www.googletagmanager.com/gtag/js?id='));
        $response->assertSee('G-VDRQRQF7R3', false);
        $response->assertSee("allow_google_signals', false", false);
        $response->assertSee("allow_ad_personalization_signals', false", false);
        $response->assertSee('anonymize_ip: true', false);

        $csp = (string) ($response->headers->get('Content-Security-Policy-Report-Only') ?? $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('https://www.googletagmanager.com', $csp);
        $this->assertStringContainsString('https://www.google-analytics.com', $csp);

        // Verify actual DOM selectors for select_item, add_payment_info, begin_checkout
        $response->assertSee('.pp-nominal-btn[data-nominal-id]:not([disabled])', false);
        $response->assertSee('.pp-pay-tile[data-method-key]:not([disabled])', false);
        $response->assertSee('[data-role="pp-confirm-submit"]:not([disabled])', false);
    }

    public function test_privacy_policy_discloses_google_analytics_4_usage(): void
    {
        $response = $this->get('/kebijakan-privasi');
        $response->assertOk();
        $response->assertSee('Google Analytics 4', false);
        $response->assertSee('https://policies.google.com/privacy', false);
    }
}
