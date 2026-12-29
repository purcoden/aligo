<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Role;
use App\Models\ServiceCategory;
use App\Models\SiteMaintenanceSetting;
use App\Models\User;
use App\Models\VipService;
use App\Models\VipTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SiteMaintenanceControlTest extends TestCase
{
    use RefreshDatabase;

    private function createAdminUser(bool $withSeoEdit = true): User
    {
        $role = Role::create([
            'name' => $withSeoEdit ? 'Administrator' : 'Viewer',
        ]);

        if ($withSeoEdit) {
            $moduleId = DB::table('modules')->where('slug', 'maintenance')->value('id')
                ?? DB::table('modules')->insertGetId([
                    'name' => 'Maintenance Website',
                    'slug' => 'maintenance',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

            DB::table('role_permissions')->insert([
                'role_id' => $role->id,
                'module_id' => $moduleId,
                'can_view' => 1,
                'can_create' => 1,
                'can_edit' => 1,
                'can_delete' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return User::create([
            'name' => 'Admin Maintenance Test',
            'email' => $withSeoEdit ? 'admin.maint@aligo.test' : 'viewer.maint@aligo.test',
            'password' => Hash::make('Password123!'),
            'role_id' => $role->id,
        ]);
    }

    private function createSampleService(): VipService
    {
        $category = ServiceCategory::create([
            'name' => 'Mobile Legends',
            'label' => 'Mobile Legends',
            'slug' => 'mobile-legends',
            'kind' => 'game',
            'is_active' => true,
        ]);

        return VipService::create([
            'code' => 'ML86',
            'name' => '86 Diamonds',
            'category' => 'Mobile Legends',
            'brand' => 'Mobile Legends',
            'type' => 'game',
            'price_basic' => 20000,
            'sell_price' => 22000,
            'status' => 'available',
        ]);
    }

    public function test_checkout_off_blocks_checkout_and_quote_with_503_while_browsing_and_history_stay_accessible(): void
    {
        $service = $this->createSampleService();
        $customer = Customer::create([
            'name' => 'Pelanggan Test',
            'username' => 'pelanggan_maint',
            'email' => 'customer.maint@aligo.test',
            'phone' => '081234567890',
            'password' => Hash::make('Password123!'),
        ]);
        $customer->forceFill(['email_verified_at' => now()])->save();

        $setting = SiteMaintenanceSetting::current();
        $setting->update([
            'checkout_enabled' => false,
            'checkout_disabled_message' => 'Checkout sedang dinonaktifkan sementara untuk maintenance rutin.',
        ]);

        // Browsing pages, product detail, login & transaction lookup remain accessible
        $this->get('/')->assertOk();
        $this->get('/masuk')->assertOk();
        $this->get('/referral')->assertOk();

        // Backend checkout quote & store are rejected with HTTP 503
        $this->postJson('/checkout/quote', [
            'service_id' => $service->id,
            'payment_method' => 'QRIS',
        ])->assertStatus(503)
            ->assertJson([
                'checkout_disabled' => true,
                'message' => 'Checkout sedang dinonaktifkan sementara untuk maintenance rutin.',
            ]);

        $this->postJson('/checkout', [
            'service_id' => $service->id,
            'target' => '12345678',
            'payment_method' => 'QRIS',
        ])->assertStatus(503)
            ->assertJson([
                'checkout_disabled' => true,
                'message' => 'Checkout sedang dinonaktifkan sementara untuk maintenance rutin.',
            ]);
    }

    public function test_popup_announcement_respects_enabled_flag_and_schedule_window(): void
    {
        $setting = SiteMaintenanceSetting::current();

        // Disabled by default -> not rendered
        $this->get('/')->assertOk()->assertDontSee('id="aligoMaintPopup"', false);

        // Enabled within active window -> rendered with version attribute
        $setting->update([
            'popup_enabled' => true,
            'popup_title' => 'Pengumuman Maintenance Terjadwal',
            'popup_message' => 'Layanan top-up sedang dalam pemeliharaan singkat.',
            'popup_version' => 2,
            'popup_starts_at' => now()->subHour(),
            'popup_ends_at' => now()->addHour(),
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee('id="aligoMaintPopup"', false)
            ->assertSee('data-popup-version="2"', false)
            ->assertSee('Pengumuman Maintenance Terjadwal');

        // Expired window -> not rendered
        $setting->update([
            'popup_starts_at' => now()->subHours(3),
            'popup_ends_at' => now()->subHour(),
        ]);

        $this->get('/')->assertOk()->assertDontSee('id="aligoMaintPopup"', false);
    }

    public function test_full_maintenance_mode_returns_503_for_public_but_bypasses_admin_webhooks_and_health(): void
    {
        $admin = $this->createAdminUser(true);

        $setting = SiteMaintenanceSetting::current();
        $setting->update([
            'full_maintenance_enabled' => true,
            'full_maintenance_title' => 'ALIGO Sedang Pemeliharaan',
            'full_maintenance_message' => 'Kami sedang melakukan upgrade sistem.',
        ]);

        // Public HTML gets 503 maintenance page
        $this->get('/')
            ->assertStatus(503)
            ->assertSee('ALIGO Sedang Pemeliharaan')
            ->assertSee('Kami sedang melakukan upgrade sistem.');

        // Public JSON gets 503 JSON
        $this->postJson('/checkout/quote', [])
            ->assertStatus(503)
            ->assertJson([
                'maintenance' => true,
            ]);

        // Health check /up bypasses maintenance
        $this->get('/up')->assertOk();

        // Admin login page bypasses maintenance
        $this->get('/admin/login')->assertOk();

        // Webhooks bypass maintenance (not blocked with maintenance=true)
        $duitkuResponse = $this->postJson('/webhooks/duitku', []);
        $this->assertFalse((bool) $duitkuResponse->json('maintenance'));

        $digiflazzResponse = $this->postJson('/webhooks/digiflazz', []);
        $this->assertFalse((bool) $digiflazzResponse->json('maintenance'));

        // Logged-in admin bypasses maintenance on both admin & storefront
        $this->actingAs($admin, 'web')->get('/admin/maintenance')->assertOk();
        $this->actingAs($admin, 'web')->get('/')->assertOk();
    }

    public function test_unauthorized_admin_is_blocked_from_maintenance_settings(): void
    {
        $unauthorized = $this->createAdminUser(false);

        $this->actingAs($unauthorized, 'web')
            ->get('/admin/maintenance')
            ->assertStatus(302);

        $this->actingAs($unauthorized, 'web')
            ->put('/admin/maintenance', [
                'checkout_enabled' => '0',
            ])
            ->assertStatus(302);
    }

    public function test_authorized_admin_update_bumps_popup_version(): void
    {
        $admin = $this->createAdminUser(true);
        $initialVersion = SiteMaintenanceSetting::current()->popup_version;

        $this->actingAs($admin, 'web')
            ->from(route('maintenance-settings.edit'))
            ->put('/admin/maintenance', [
                'checkout_enabled' => '0',
                'checkout_disabled_message' => 'Checkout ditutup sementara.',
                'popup_enabled' => '1',
                'popup_title' => 'Info Pembaruan Baru',
                'popup_message' => 'Sistem sedang diperbarui.',
                'full_maintenance_enabled' => '0',
                'full_maintenance_title' => 'Sedang Dalam Pemeliharaan',
                'full_maintenance_message' => 'Mohon tunggu sebentar.',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('maintenance-settings.edit'));

        $updated = SiteMaintenanceSetting::current();
        $this->assertFalse($updated->checkout_enabled);
        $this->assertTrue($updated->popup_enabled);
        $this->assertNotSame($initialVersion, $updated->popup_version);
        $this->assertSame($admin->id, $updated->updated_by);
    }

    public function test_existing_paid_transactions_remain_intact_when_checkout_is_disabled(): void
    {
        $service = $this->createSampleService();

        $trx = VipTransaction::create([
            'reference' => 'ALG-TEST-MAINT-001',
            'kind' => 'game',
            'service_code' => $service->code,
            'service_name' => $service->name,
            'target' => '12345678',
            'price' => 22000,
            'payment_method' => 'QRIS',
            'payment_status' => 'paid',
            'status' => 'processing',
        ]);

        SiteMaintenanceSetting::current()->update([
            'checkout_enabled' => false,
        ]);

        $trx->refresh();
        $this->assertSame('paid', $trx->payment_status);
        $this->assertSame('processing', $trx->status);
    }

    public function test_guest_and_logged_in_customer_cannot_access_or_modify_maintenance_settings(): void
    {
        $customer = Customer::create([
            'name' => 'Customer Biasa',
            'username' => 'customer_biasa',
            'email' => 'customer.biasa@aligo.test',
            'phone' => '081234567891',
            'password' => Hash::make('Password123!'),
        ]);

        // Guest redirected to admin login
        $this->get('/admin/maintenance')->assertRedirect('/admin/login');
        $this->put('/admin/maintenance', ['checkout_enabled' => '0'])->assertRedirect('/admin/login');

        // Logged-in customer (guard 'customer') cannot access or update admin maintenance settings
        $this->actingAs($customer, 'customer')
            ->get('/admin/maintenance')
            ->assertRedirect('/admin/login');

        $this->actingAs($customer, 'customer')
            ->put('/admin/maintenance', ['checkout_enabled' => '0', 'full_maintenance_enabled' => '1'])
            ->assertRedirect('/admin/login');

        // Settings remain untouched
        $current = SiteMaintenanceSetting::current();
        $this->assertTrue($current->checkout_enabled);
        $this->assertFalse($current->full_maintenance_enabled);
    }

    public function test_full_maintenance_503_sets_no_store_and_retry_after_headers_and_bypasses_all_webhooks(): void
    {
        SiteMaintenanceSetting::current()->update([
            'full_maintenance_enabled' => true,
            'full_maintenance_title' => 'Maintenance <script>alert(1)</script>',
            'full_maintenance_message' => 'Sedang pemeliharaan.',
        ]);

        // HTML 503 includes Retry-After, no-store, and escapes XSS payload
        $html = $this->get('/');
        $html->assertStatus(503)
            ->assertHeader('Retry-After', '300')
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('Maintenance &lt;script&gt;alert(1)&lt;/script&gt;', false);
        $this->assertStringContainsString('no-store', (string) $html->headers->get('Cache-Control'));

        // JSON 503 includes Retry-After & no-store
        $json = $this->postJson('/checkout/quote', []);
        $json->assertStatus(503)->assertHeader('Retry-After', '300');
        $this->assertStringContainsString('no-store', (string) $json->headers->get('Cache-Control'));

        // All active webhook endpoints bypass Full Maintenance Mode
        foreach (['/webhooks/duitku', '/webhooks/digiflazz', '/webhooks/vipayment'] as $webhookPath) {
            $res = $this->postJson($webhookPath, []);
            $this->assertFalse((bool) $res->json('maintenance'), "Webhook {$webhookPath} should bypass maintenance.");
        }
    }

    public function test_popup_escapes_xss_payload_in_title_and_message(): void
    {
        SiteMaintenanceSetting::current()->update([
            'popup_enabled' => true,
            'popup_title' => 'Info <img src=x onerror=alert(1)>',
            'popup_message' => 'Pesan <script>evil()</script>',
            'popup_version' => 'v-xss-test',
        ]);

        $this->get('/')
            ->assertOk()
            ->assertDontSee('<img src=x onerror=alert(1)>', false)
            ->assertDontSee('<script>evil()</script>', false)
            ->assertSee('Info &lt;img src=x onerror=alert(1)&gt;', false)
            ->assertDontSee('aligo-mpopup__visual', false)
            ->assertDontSee('data-mpopup-close', false)
            ->assertSee('id="aligoMaintPopupOk"', false);
    }

    public function test_purchase_panel_distinguishes_checkout_maintenance_from_generic_errors(): void
    {
        $js = file_get_contents(public_path('assets/js/purchase-panel.js'));
        $this->assertNotFalse($js);

        // Recognizes HTTP 503 checkout_disabled / maintenance and shows dedicated modal
        $this->assertStringContainsString('response.status === 503', $js);
        $this->assertStringContainsString('body.checkout_disabled', $js);
        $this->assertStringContainsString('Checkout Sedang Maintenance', $js);
        $this->assertStringContainsString('showCheckoutMaintenanceModal', $js);

        // Preserves generic failure handling for normal non-maintenance errors
        $this->assertStringContainsString('Pesanan belum dapat diproses', $js);

        // Checkout maintenance modal cannot be dismissed via backdrop click
        $maintModalPos = strpos($js, 'function showCheckoutMaintenanceModal');
        $this->assertNotFalse($maintModalPos);
        $maintModalSlice = substr($js, $maintModalPos, 3200);
        $this->assertStringNotContainsString('if (e.target === overlay) closeModal()', $maintModalSlice);
    }

    public function test_admin_popup_preview_modal_is_static_and_blocks_backdrop_and_escape(): void
    {
        $admin = $this->createAdminUser(true);

        $this->actingAs($admin, 'web')
            ->get('/admin/maintenance')
            ->assertOk()
            ->assertSee('data-bs-backdrop="static"', false)
            ->assertSee('data-bs-keyboard="false"', false);
    }

    public function test_full_maintenance_uses_default_illustration_and_omits_message_when_empty(): void
    {
        $admin = $this->createAdminUser(true);

        $this->actingAs($admin, 'web')
            ->from(route('maintenance-settings.edit'))
            ->put('/admin/maintenance', [
                'checkout_enabled' => '1',
                'checkout_disabled_message' => 'Checkout ditutup sementara.',
                'popup_enabled' => '0',
                'full_maintenance_enabled' => '1',
                'full_maintenance_title' => 'Pemeliharaan Terjadwal',
                'full_maintenance_message' => '',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('maintenance-settings.edit'));

        $setting = SiteMaintenanceSetting::current();
        $this->assertNull($setting->full_maintenance_message);
        $this->assertNull($setting->full_maintenance_image_path);

        // Guest sees 503 with open layout (no card), safe illustration fallback, and no default developer message
        auth()->guard('web')->logout();
        $response = $this->get('/')
            ->assertStatus(503)
            ->assertSee('Pemeliharaan Terjadwal')
            ->assertDontSee('class="maint-card"', false)
            ->assertDontSee('class="maint-message"', false)
            ->assertDontSee(SiteMaintenanceSetting::DEFAULT_MAINTENANCE_MESSAGE);

        if (is_file(public_path(SiteMaintenanceSetting::DEFAULT_MAINTENANCE_IMAGE))) {
            $response->assertSee(SiteMaintenanceSetting::DEFAULT_MAINTENANCE_IMAGE, false);
        } else {
            $response->assertDontSee('class="maint-visual"', false);
        }
    }

    public function test_admin_can_upload_replace_and_reset_full_maintenance_illustration(): void
    {
        Storage::fake('public');
        config()->set('media.disk', 'public');
        config()->set('media.optimize.enabled', false);

        $admin = $this->createAdminUser(true);
        $firstImage = UploadedFile::fake()->image('maint-1.png', 400, 320);

        $this->actingAs($admin, 'web')
            ->from(route('maintenance-settings.edit'))
            ->put('/admin/maintenance', [
                'checkout_enabled' => '1',
                'checkout_disabled_message' => 'Checkout ditutup sementara.',
                'popup_enabled' => '0',
                'full_maintenance_enabled' => '1',
                'full_maintenance_title' => 'Maintenance Custom Visual',
                'full_maintenance_message' => 'Estimasi selesai pukul 22.00 WIB.',
                'full_maintenance_image' => $firstImage,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('maintenance-settings.edit'));

        $setting = SiteMaintenanceSetting::current();
        $firstPath = (string) $setting->full_maintenance_image_path;
        $this->assertStringStartsWith('maintenance/illustrations/', $firstPath);
        Storage::disk('public')->assertExists($firstPath);

        // Public 503 renders uploaded custom illustration
        auth()->guard('web')->logout();
        $this->get('/')
            ->assertStatus(503)
            ->assertSee($firstPath, false)
            ->assertSee('Estimasi selesai pukul 22.00 WIB.');

        // Replace with a second image -> old image deleted, new image stored
        $secondImage = UploadedFile::fake()->image('maint-2.jpg', 500, 400);
        $this->actingAs($admin, 'web')
            ->from(route('maintenance-settings.edit'))
            ->put('/admin/maintenance', [
                'checkout_enabled' => '1',
                'checkout_disabled_message' => 'Checkout ditutup sementara.',
                'popup_enabled' => '0',
                'full_maintenance_enabled' => '1',
                'full_maintenance_title' => 'Maintenance Custom Visual',
                'full_maintenance_message' => '',
                'full_maintenance_image' => $secondImage,
            ])
            ->assertSessionHasNoErrors();

        $setting = SiteMaintenanceSetting::current();
        $secondPath = (string) $setting->full_maintenance_image_path;
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);

        // Reset back to default system illustration
        $this->actingAs($admin, 'web')
            ->from(route('maintenance-settings.edit'))
            ->put('/admin/maintenance', [
                'checkout_enabled' => '1',
                'checkout_disabled_message' => 'Checkout ditutup sementara.',
                'popup_enabled' => '0',
                'full_maintenance_enabled' => '1',
                'full_maintenance_title' => 'Maintenance Default Lagi',
                'full_maintenance_message' => '',
                'remove_full_maintenance_image' => '1',
            ])
            ->assertSessionHasNoErrors();

        $setting = SiteMaintenanceSetting::current();
        $this->assertNull($setting->full_maintenance_image_path);
        Storage::disk('public')->assertMissing($secondPath);
    }

    public function test_full_maintenance_image_rejects_svg_and_oversized_files(): void
    {
        Storage::fake('public');
        config()->set('media.disk', 'public');

        $admin = $this->createAdminUser(true);

        // Reject SVG (XSS vector)
        $svg = UploadedFile::fake()->createWithContent('evil.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->actingAs($admin, 'web')
            ->from(route('maintenance-settings.edit'))
            ->put('/admin/maintenance', [
                'checkout_enabled' => '1',
                'checkout_disabled_message' => 'Checkout ditutup sementara.',
                'popup_enabled' => '0',
                'full_maintenance_enabled' => '0',
                'full_maintenance_title' => 'Maintenance',
                'full_maintenance_image' => $svg,
            ])
            ->assertSessionHasErrors(['full_maintenance_image']);

        // Reject oversized (>2MB)
        $huge = UploadedFile::fake()->create('huge.png', 2500, 'image/png');
        $this->actingAs($admin, 'web')
            ->from(route('maintenance-settings.edit'))
            ->put('/admin/maintenance', [
                'checkout_enabled' => '1',
                'checkout_disabled_message' => 'Checkout ditutup sementara.',
                'popup_enabled' => '0',
                'full_maintenance_enabled' => '0',
                'full_maintenance_title' => 'Maintenance',
                'full_maintenance_image' => $huge,
            ])
            ->assertSessionHasErrors(['full_maintenance_image']);

        $this->assertNull(SiteMaintenanceSetting::current()->full_maintenance_image_path);
    }
}
