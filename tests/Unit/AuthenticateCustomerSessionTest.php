<?php

namespace Tests\Unit;

use App\Http\Middleware\AuthenticateCustomerSession;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class AuthenticateCustomerSessionTest extends TestCase
{
    private function request(Store $session): Request
    {
        $request = Request::create('http://aligo.test/dashboard');
        $request->setLaravelSession($session);

        return $request;
    }

    private function customer(string $hash): Customer
    {
        $customer = new Customer();
        $customer->setRawAttributes(['id' => 7, 'password' => $hash, 'is_active' => 1], true);
        $customer->exists = true;

        return $customer;
    }

    public function test_session_is_kept_until_password_changes_then_logged_out(): void
    {
        $session = new Store('test', new ArraySessionHandler(120));
        $guard   = Auth::guard('customer');
        $next    = fn() => new Response('ok');

        $guard->setUser($this->customer('hash-old'));
        $middleware = new AuthenticateCustomerSession();

        $first = $middleware->handle($this->request($session), $next);
        $this->assertSame(200, $first->getStatusCode());

        $again = $middleware->handle($this->request($session), $next);
        $this->assertSame(200, $again->getStatusCode(), 'sandi sama -> sesi tetap sah');

        // Sandi diganti dari perangkat lain: sesi ini membawa sidik jari lama.
        $guard->setUser($this->customer('hash-new'));
        $revoked = $middleware->handle($this->request($session), $next);

        $this->assertSame(302, $revoked->getStatusCode());
        $this->assertStringContainsString('/masuk', $revoked->headers->get('Location'));
    }

    public function test_guests_pass_through_untouched(): void
    {
        $session = new Store('test', new ArraySessionHandler(120));

        $response = (new AuthenticateCustomerSession())->handle($this->request($session), fn() => new Response('ok'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertFalse($session->has('password_hash_customer'));
    }
}
