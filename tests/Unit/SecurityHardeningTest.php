<?php

namespace Tests\Unit;

use App\Http\Middleware\SecurityHeaders;
use App\Models\VipTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    public function test_security_headers_are_added_and_hsts_only_on_https(): void
    {
        $middleware = new SecurityHeaders();

        $plain = $middleware->handle(Request::create('http://aligo.test/'), fn() => new Response('ok'));
        $this->assertSame('SAMEORIGIN', $plain->headers->get('X-Frame-Options'));
        $this->assertSame('nosniff', $plain->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString("frame-ancestors 'self'", $plain->headers->get('Content-Security-Policy'));
        $this->assertFalse($plain->headers->has('Strict-Transport-Security'));

        $secure = $middleware->handle(Request::create('https://aligo.test/'), fn() => new Response('ok'));
        $this->assertTrue($secure->headers->has('Strict-Transport-Security'));
    }

    public function test_security_headers_do_not_override_existing_ones(): void
    {
        $response = (new SecurityHeaders())->handle(
            Request::create('http://aligo.test/'),
            fn() => new Response('ok', 200, ['X-Frame-Options' => 'DENY'])
        );

        $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));
    }

    public function test_admin_public_registration_route_is_gone(): void
    {
        $this->assertFalse(Route::has('register'));
    }

    public function test_reference_has_long_random_suffix_and_fits_column(): void
    {
        $reference = VipTransaction::newReference();

        $this->assertMatchesRegularExpression('/^ALG\d{12}[A-Z0-9]{10}$/', $reference);
        $this->assertLessThanOrEqual(32, strlen($reference));
        $this->assertNotSame($reference, VipTransaction::newReference());
    }

    public function test_masked_email_hides_local_part(): void
    {
        $t = new VipTransaction(['customer_email' => 'budi.santoso@gmail.com']);
        $this->assertSame('bu***@gmail.com', $t->masked_email);

        $this->assertNull((new VipTransaction(['customer_email' => null]))->masked_email);
    }
}
