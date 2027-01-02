<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\CheckoutGuardEvent;
use App\Models\Module;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Support\Checkout\CheckoutGuardEventRecorder;
use App\Support\Checkout\CheckoutVelocityGuard;
use App\Support\Registration\ClientKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class CheckoutGuardMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private function createAdminWithRolesAccess(bool $canView = true, bool $canEdit = false): User
    {
        $role = Role::create(['name' => 'role-' . uniqid()]);
        $module = Module::firstOrCreate(['slug' => 'roles'], ['name' => 'Role Permission']);

        RolePermission::create([
            'role_id'    => $role->id,
            'module_id'  => $module->id,
            'can_view'   => $canView,
            'can_create' => false,
            'can_edit'   => $canEdit,
            'can_delete' => false,
        ]);

        return User::factory()->create([
            'role_id' => $role->id,
        ]);
    }

    public function test_recorder_masks_ip_and_target_and_never_stores_raw_device_token(): void
    {
        $rawDevice = 'dev-secret-raw-token-999999999999';
        $rawIp = '203.0.113.45';
        $rawTarget = '081234567890';

        $req = Request::create('/checkout', 'POST', [], [
            ClientKey::DEVICE_COOKIE => $rawDevice,
        ], [], ['REMOTE_ADDR' => $rawIp]);

        $recorder = new CheckoutGuardEventRecorder();
        $recorder->persist([
            'event_type'       => CheckoutGuardEvent::TYPE_BLOCKED,
            'limiter'          => CheckoutGuardEvent::LIMITER_IP,
            'ip_masked'        => CheckoutGuardEventRecorder::maskIp($rawIp),
            'ip_hash'          => CheckoutGuardEventRecorder::pseudonym('ip', $rawIp),
            'device_hash'      => CheckoutGuardEventRecorder::pseudonym('dev', $rawDevice),
            'target_masked'    => CheckoutGuardEventRecorder::maskTarget($rawTarget),
            'target_hash'      => CheckoutGuardEventRecorder::pseudonym('tgt', $rawTarget),
            'retry_after'      => 120,
            'http_status'      => 429,
            'is_authenticated' => false,
            'service_code'     => 'ML5',
            'occurred_at'      => now(),
            'created_at'       => now(),
        ]);

        $event = CheckoutGuardEvent::firstOrFail();
        $this->assertSame('203.0.113.xxx', $event->ip_masked);
        $this->assertSame('081***90', $event->target_masked);
        $this->assertSame(16, strlen($event->ip_hash));
        $this->assertSame(16, strlen((string) $event->device_hash));
        $this->assertNotSame($rawDevice, $event->device_hash);
        $this->assertStringNotContainsString($rawDevice, json_encode($event->toArray()));
        $this->assertStringNotContainsString($rawIp, json_encode($event->toArray()));
    }

    public function test_false_positive_heuristic_flags_blocked_event_after_multiple_failed_or_multi_target_checkouts(): void
    {
        $recorder = new CheckoutGuardEventRecorder();
        $ipHash = CheckoutGuardEventRecorder::pseudonym('ip', '198.51.100.7');
        $devHash = CheckoutGuardEventRecorder::pseudonym('dev', 'dev-shared-001');

        // Two prior failed checkouts in the same 15m window (e.g., typo voucher)
        for ($i = 0; $i < 2; $i++) {
            CheckoutGuardEvent::create([
                'event_type'  => CheckoutGuardEvent::TYPE_CHECKOUT_FAILED,
                'ip_masked'   => '198.51.100.xxx',
                'ip_hash'     => $ipHash,
                'device_hash' => $devHash,
                'http_status' => 422,
                'occurred_at' => now()->subMinutes(2),
                'created_at'  => now()->subMinutes(2),
            ]);
        }

        $recorder->persist([
            'event_type'       => CheckoutGuardEvent::TYPE_BLOCKED,
            'limiter'          => CheckoutGuardEvent::LIMITER_IP,
            'ip_masked'        => '198.51.100.xxx',
            'ip_hash'          => $ipHash,
            'device_hash'      => $devHash,
            'target_masked'    => '232***67',
            'target_hash'      => CheckoutGuardEventRecorder::pseudonym('tgt', '2320354267'),
            'retry_after'      => 300,
            'http_status'      => 429,
            'is_authenticated' => true,
            'occurred_at'      => now(),
            'created_at'       => now(),
        ]);

        $blocked = CheckoutGuardEvent::where('event_type', CheckoutGuardEvent::TYPE_BLOCKED)->firstOrFail();
        $this->assertTrue($blocked->false_positive_suspected);
    }

    public function test_velocity_guard_ttl_and_limits_enforce_and_recover_cleanly(): void
    {
        config([
            'checkout.velocity.enabled'       => true,
            'checkout.velocity.ttl_seconds'   => 900,
            'checkout.velocity.ip_max'        => 8,
            'checkout.velocity.device_max'    => 3,
            'checkout.velocity.target_ip_max' => 5,
        ]);

        $guard = new CheckoutVelocityGuard();
        $req = Request::create('/checkout', 'POST', [], [
            ClientKey::DEVICE_COOKIE => '0123456789abcdef0123456789abcdef',
        ], [], ['REMOTE_ADDR' => '198.51.100.88']);

        $guard->clear($req, 'uid-ttl-1');

        for ($i = 0; $i < 3; $i++) {
            $status = $guard->check($req, 'uid-ttl-' . $i);
            $this->assertFalse($status['blocked']);
            $guard->hit($req, 'uid-ttl-' . $i);
        }

        $blocked = $guard->check($req, 'uid-ttl-99');
        $this->assertTrue($blocked['blocked']);
        $this->assertSame('device', $blocked['limiter']);
        $this->assertGreaterThan(0, $blocked['retry_after']);
        $this->assertLessThanOrEqual(900, $blocked['retry_after']);

        $guard->clear($req, 'uid-ttl-99');
        $this->assertFalse($guard->check($req, 'uid-ttl-99')['blocked']);
    }

    public function test_dashboard_requires_authorized_admin_and_renders_csp_compliant_real_data(): void
    {
        config([
            'security.csp_enforce'     => true,
            'security.csp_report_only' => false,
        ]);

        // 1. Guest redirected to admin login
        $this->get('/admin/security/checkout-guard')->assertRedirect('/admin/login');

        // 2. User without roles.view permission is denied (302 redirect for web, 403 for AJAX)
        $unauthorized = $this->createAdminWithRolesAccess(canView: false, canEdit: false);
        $this->actingAs($unauthorized, 'web')
            ->get('/admin/security/checkout-guard')
            ->assertRedirect(route('dashboard'));
        $this->actingAs($unauthorized, 'web')
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->get('/admin/security/checkout-guard')
            ->assertForbidden();

        // 3. Seed real DB event
        $event = CheckoutGuardEvent::create([
            'event_type'               => CheckoutGuardEvent::TYPE_BLOCKED,
            'limiter'                  => CheckoutGuardEvent::LIMITER_TARGET_IP,
            'ip_masked'                => '203.0.113.xxx',
            'ip_hash'                  => 'a1b2c3d4e5f60718',
            'device_hash'              => '1122334455667788',
            'target_masked'            => '123***89',
            'retry_after'              => 420,
            'http_status'              => 429,
            'false_positive_suspected' => true,
            'occurred_at'              => now(),
            'created_at'               => now(),
        ]);

        // 4. Authorized admin sees dashboard with real data & strict nonce CSP
        $admin = $this->createAdminWithRolesAccess(canView: true, canEdit: true);
        $resp = $this->actingAs($admin, 'web')
            ->get('/admin/security/checkout-guard?period=24h&limiter=target_ip');

        $resp->assertOk();
        $resp->assertSee('Checkout Velocity Guard');
        $resp->assertSee('203.0.113.xxx');
        $resp->assertSee('1122334455667788');
        $resp->assertSee('420 dtk');

        $csp = (string) $resp->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/script-src[^;]*'nonce-[^']+'/", $csp);
        $this->assertDoesNotMatchRegularExpression("/script-src[^;]*'unsafe-inline'/", $csp);

        $html = (string) $resp->getContent();
        $this->assertDoesNotMatchRegularExpression('/\s+on[a-z]+\s*=\s*["\']/i', $html);

        // 5. Admin with roles.edit can record review note & writes ActivityLog
        $this->actingAs($admin, 'web')
            ->post("/admin/security/checkout-guard/{$event->id}/review", [
                'false_positive_suspected' => 1,
                'false_positive_note'      => 'IP Wi-Fi kampus terkonfirmasi pelanggan sah.',
            ])
            ->assertRedirect();

        $event->refresh();
        $this->assertSame('IP Wi-Fi kampus terkonfirmasi pelanggan sah.', $event->false_positive_note);
        $this->assertSame($admin->id, $event->reviewed_by);
        $this->assertTrue(
            ActivityLog::where('activity', 'CHECKOUT_GUARD_REVIEW')->where('user_id', $admin->id)->exists()
        );

        // 6. Read-only admin without roles.edit cannot submit review
        $viewerOnly = $this->createAdminWithRolesAccess(canView: true, canEdit: false);
        $this->actingAs($viewerOnly, 'web')
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->post("/admin/security/checkout-guard/{$event->id}/review", [
                'false_positive_suspected' => 0,
                'false_positive_note'      => 'Blocked',
            ])
            ->assertForbidden();
    }
}
