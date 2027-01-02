<?php

namespace Tests\Feature;

use App\Support\Checkout\CheckoutVelocityGuard;
use App\Support\Registration\ClientKey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class CheckoutVelocityGuardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'checkout.velocity.enabled'       => true,
            'checkout.velocity.ttl_seconds'   => 900,
            'checkout.velocity.ip_max'        => 8,
            'checkout.velocity.device_max'    => 8,
            'checkout.velocity.target_ip_max' => 5,
        ]);
    }

    private function makeRequest(string $ip = '203.0.113.10', ?string $device = 'dev-abc1234567890'): Request
    {
        $cookies = $device !== null ? [ClientKey::DEVICE_COOKIE => $device] : [];
        $req = Request::create('/checkout', 'POST', [], $cookies, [], ['REMOTE_ADDR' => $ip]);
        return $req;
    }

    public function test_target_ip_limit_blocks_repeated_unpaid_attempts_without_locking_other_ips(): void
    {
        $guard = new CheckoutVelocityGuard();
        $reqA = $this->makeRequest('203.0.113.11', 'dev-aaaa111122223333');
        $reqB = $this->makeRequest('203.0.113.12', 'dev-bbbb111122223333');
        $target = '2320354267';

        $guard->clear($reqA, $target);
        $guard->clear($reqB, $target);

        for ($i = 0; $i < 5; $i++) {
            $status = $guard->check($reqA, $target);
            $this->assertFalse($status['blocked'], "Attempt {$i} should be allowed");
            $guard->hit($reqA, $target);
        }

        // 6th attempt from same IP & target must be blocked
        $blocked = $guard->check($reqA, $target);
        $this->assertTrue($blocked['blocked']);
        $this->assertSame('target_ip', $blocked['limiter']);
        $this->assertGreaterThan(0, $blocked['retry_after']);

        // Legitimate buyer from a different IP targeting the same account is NOT locked out
        $otherIpStatus = $guard->check($reqB, $target);
        $this->assertFalse($otherIpStatus['blocked']);

        // Recovery via clear() restores access cleanly
        $guard->clear($reqA, $target);
        $this->assertFalse($guard->check($reqA, $target)['blocked']);
    }

    public function test_ip_limit_blocks_rotating_targets_and_emails(): void
    {
        $guard = new CheckoutVelocityGuard();
        $req = $this->makeRequest('203.0.113.21', null);

        for ($i = 0; $i < 8; $i++) {
            $t = 'target-' . $i;
            $guard->clear($req, $t);
        }

        for ($i = 0; $i < 8; $i++) {
            $t = 'target-' . $i;
            $this->assertFalse($guard->check($req, $t)['blocked']);
            $guard->hit($req, $t);
        }

        $blocked = $guard->check($req, 'target-99');
        $this->assertTrue($blocked['blocked']);
        $this->assertSame('ip', $blocked['limiter']);

        // Clean up
        $guard->clear($req, 'target-99');
    }

    public function test_disabled_flag_bypasses_guard(): void
    {
        config(['checkout.velocity.enabled' => false]);
        $guard = new CheckoutVelocityGuard();
        $req = $this->makeRequest('203.0.113.31', 'dev-cccc111122223333');

        for ($i = 0; $i < 12; $i++) {
            $guard->hit($req, 'same-target');
        }

        $this->assertFalse($guard->check($req, 'same-target')['blocked']);
    }
}
