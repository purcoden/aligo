<?php

namespace Tests\Feature;

use App\Http\Controllers\Store\PaymentController;
use App\Models\Module;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Payment\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use ReflectionMethod;
use Tests\TestCase;

class SecurityAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_edit_json_blocks_non_admin_from_reading_higher_privilege_role(): void
    {
        $adminRole = Role::create(['name' => 'Administrator']);
        $staffRole = Role::create(['name' => 'Operator']);
        $rolesMod  = Module::create(['name' => 'Roles', 'slug' => 'roles']);

        RolePermission::create([
            'role_id'    => $staffRole->id,
            'module_id'  => $rolesMod->id,
            'can_view'   => true,
            'can_create' => true,
            'can_edit'   => true,
            'can_delete' => false,
        ]);

        $staff = User::factory()->create(['role_id' => $staffRole->id]);

        $this->actingAs($staff)
            ->getJson(route('roles.edit_json', $adminRole->id))
            ->assertStatus(403);
    }

    public function test_role_sync_permissions_skips_nonexistent_module_ids_without_error(): void
    {
        $adminRole = Role::create(['name' => 'Administrator']);
        $rolesMod  = Module::create(['name' => 'Roles', 'slug' => 'roles']);

        RolePermission::create([
            'role_id'    => $adminRole->id,
            'module_id'  => $rolesMod->id,
            'can_view'   => true,
            'can_create' => true,
            'can_edit'   => true,
            'can_delete' => true,
        ]);

        $admin = User::factory()->create(['role_id' => $adminRole->id]);

        $this->actingAs($admin)
            ->post(route('roles.store'), [
                'name'        => 'Kasir',
                'permissions' => [
                    $rolesMod->id => ['view' => '1'],
                    999999        => ['view' => '1', 'delete' => '1'],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $kasir = Role::where('name', 'Kasir')->firstOrFail();
        $this->assertDatabaseHas('role_permissions', [
            'role_id'   => $kasir->id,
            'module_id' => $rolesMod->id,
            'can_view'  => 1,
        ]);
        $this->assertDatabaseMissing('role_permissions', [
            'role_id'   => $kasir->id,
            'module_id' => 999999,
        ]);
    }

    public function test_payment_controller_is_safe_remote_url_rejects_ipv6_loopback_and_local_hosts(): void
    {
        $controller = app(PaymentController::class);
        $method = new ReflectionMethod($controller, 'isSafeRemoteUrl');
        $method->setAccessible(true);

        $this->assertFalse($method->invoke($controller, 'http://[::1]/secret.png'));
        $this->assertFalse($method->invoke($controller, 'https://[::ffff:127.0.0.1]/qris.png'));
        $this->assertFalse($method->invoke($controller, 'http://127.0.0.1/qris.png'));
        $this->assertFalse($method->invoke($controller, 'http://169.254.169.254/latest/meta-data/'));
        $this->assertFalse($method->invoke($controller, 'https://sub.localhost/qris.png'));
        $this->assertFalse($method->invoke($controller, 'https://metadata.google.internal/qris.png'));
        $this->assertFalse($method->invoke($controller, 'file:///etc/passwd'));
        $this->assertTrue($method->invoke($controller, 'https://cdn.example.invalid/qris.png'));
    }

    public function test_payment_service_apply_ignores_stale_payment_reference_under_lock(): void
    {
        Http::fake();

        $cat = ServiceCategory::create([
            'kind'       => 'game',
            'name'       => 'Mobile Legends',
            'slug'       => 'ml-race',
            'label'      => 'ML',
            'input_type' => 'game_id_zone',
            'is_active'  => true,
        ]);

        $svc = VipService::create([
            'service_category_id' => $cat->id,
            'kind'                => 'game',
            'provider'            => 'digiflazz',
            'code'                => 'ML86',
            'name'                => '86 Diamonds',
            'category'            => 'Mobile Legends',
            'status'              => 'available',
            'is_active'           => true,
            'price_basic'         => 18000,
            'price_premium'       => 18000,
            'price_special'       => 18000,
            'margin_type'         => 'percent',
            'margin_value'        => 10,
        ]);

        $trx = VipTransaction::create([
            'reference'         => 'ALIGO-RACE-001',
            'vip_service_id'    => $svc->id,
            'kind'              => 'game',
            'provider'          => 'digiflazz',
            'service_code'      => 'ML86',
            'service_name'      => '86 Diamonds',
            'target'            => '12345678',
            'zone'              => '1234',
            'cost_price'        => 18000,
            'sell_price'        => 19800,
            'payment_amount'    => 19800,
            'status'            => VipTransaction::STATUS_UNPAID,
            'payment_status'    => VipTransaction::PAY_UNPAID,
            'payment_gateway'   => VipTransaction::GATEWAY_DUITKU,
            'payment_reference' => 'ALIGO-RACE-001-1',
            'payment_attempt'   => 1,
        ]);

        // Ambil snapshot attempt lama (-1), lalu DB berpindah ke attempt baru (-2).
        $staleSnapshot = VipTransaction::findOrFail($trx->id);
        $trx->update([
            'payment_reference' => 'ALIGO-RACE-001-2',
            'payment_attempt'   => 2,
        ]);

        $service = app(PaymentService::class);
        $apply = new ReflectionMethod($service, 'apply');
        $apply->setAccessible(true);

        // Callback gagal dari attempt lama (-1) tidak boleh membatalkan attempt baru (-2).
        $apply->invoke($service, $staleSnapshot, VipTransaction::PAY_FAILED, [], false);

        $trx->refresh();
        $this->assertSame(VipTransaction::PAY_UNPAID, $trx->payment_status);
        $this->assertSame(VipTransaction::STATUS_UNPAID, $trx->status);
        $this->assertSame('ALIGO-RACE-001-2', $trx->payment_reference);
    }
}
