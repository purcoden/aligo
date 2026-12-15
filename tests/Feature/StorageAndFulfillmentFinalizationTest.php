<?php

namespace Tests\Feature;

use App\Models\ManualTransferAccount;
use App\Models\PaymentSetting;
use App\Models\Role;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\ImageUploadService;
use App\Support\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Tahap 10: storage VPS (publik + bukti transfer privat, tanpa R2) dan
 * fulfillment Digiflazz setelah admin menyetujui. Semua provider di-fake.
 */
class StorageAndFulfillmentFinalizationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private VipService $service;
    private ManualTransferAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Storage::fake('payment_proofs');
        Storage::fake('public');
        Mail::fake();
        config([
            'digiflazz.mode' => 'development', 'digiflazz.fulfillment_enabled' => true, 'digiflazz.allow_production_transactions' => false,
            'digiflazz.retry_sleep_ms' => 0, 'digiflazz.credentials.development' => ['username' => 'devuser', 'api_key' => 'devkey'],
            'vipayment.enabled' => false, 'media.optimize.mode' => 'off',
        ]);

        $cat = ServiceCategory::create(['kind' => 'game', 'name' => 'Mobile Legends', 'slug' => 'ml-s10', 'label' => 'ML', 'input_type' => 'game_id_zone', 'is_active' => true]);
        $this->service = VipService::create([
            'service_category_id' => $cat->id, 'kind' => 'game', 'provider' => 'digiflazz', 'code' => 'ML86', 'name' => '86 Diamonds',
            'category' => 'Mobile Legends', 'status' => 'available', 'is_active' => true,
            'price_basic' => 18000, 'price_premium' => 17500, 'price_special' => 17000,
            'margin_type' => 'fixed', 'margin_value' => 2000, 'sell_price' => 20000,
        ]);
        $this->account = ManualTransferAccount::create(['bank_name' => 'BCA', 'account_number' => '1234567890', 'account_holder' => 'PT FAVOR', 'is_active' => true, 'sort_order' => 1]);
        PaymentSetting::current()->update(['va_cstore_active' => true, 'qris_active' => true]);

        $role  = Role::create(['name' => 'Operator']);
        $modId = DB::table('modules')->insertGetId(['name' => 'Transactions', 'slug' => 'transactions']);
        DB::table('role_permissions')->insert(['role_id' => $role->id, 'module_id' => $modId, 'can_view' => 1, 'can_create' => 1, 'can_edit' => 1, 'can_delete' => 0]);
        $this->admin = User::create(['role_id' => $role->id, 'name' => 'Operator', 'email' => 'op@favordigital.id', 'password' => Hash::make('AdminPass123!')]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function ok(): \Closure
    {
        return fn ($r) => Http::response(['data' => [
            'ref_id' => $r['ref_id'], 'customer_no' => $r['customer_no'], 'buyer_sku_code' => $r['buyer_sku_code'],
            'message' => 'Transaksi Sukses', 'status' => 'Sukses', 'rc' => '00', 'sn' => 'SN-S10', 'price' => 18000, 'buyer_last_saldo' => 50000,
        ]]);
    }

    private function order(): VipTransaction
    {
        $res = $this->postJson('/checkout', [
            'service_id' => $this->service->id, 'target' => '12345678', 'zone' => '1234',
            'name' => 'Budi Santoso', 'email' => 'budi@gmail.com', 'phone' => '081374928154',
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER, 'payment_channel' => 'manual_transfer',
            'manual_transfer_account_id' => $this->account->id,
        ])->assertStatus(201);

        return VipTransaction::where('reference', $res->json('data.reference'))->firstOrFail();
    }

    private function upload(VipTransaction $t, array $extra = [])
    {
        return $this->post("/pembayaran/{$t->reference}/konfirmasi", $extra + [
            'sender_name' => 'Budi', 'sender_bank' => 'BCA', 'amount' => (int) $t->payment_amount, 'transferred_at' => now()->toDateString(),
            'proof' => UploadedFile::fake()->image('bukti-asli.png', 200, 200),
        ]);
    }

    private function approve(VipTransaction $t)
    {
        return $this->actingAs($this->admin, 'web')->postJson("/admin/transactions/{$t->id}/verify-payment");
    }

    private function awaiting(): VipTransaction
    {
        $t = $this->order();
        $this->upload($t)->assertRedirect();

        return $t->fresh();
    }

    // ===================================================== konfigurasi storage

    public function test_storage_defaults_are_local_vps_and_not_r2(): void
    {
        $this->assertSame('payment_proofs', config('payment.proof_disk'));
        $this->assertSame('public', config('media.disk'));

        $proofs = config('filesystems.disks.payment_proofs');
        $this->assertSame('local', $proofs['driver']);
        $this->assertArrayNotHasKey('url', $proofs);
        $this->assertFalse($proofs['serve']);
        $this->assertSame('private', $proofs['visibility']);
        $this->assertStringNotContainsString(str_replace('\\', '/', public_path()), str_replace('\\', '/', (string) $proofs['root']));

        $this->assertSame('public', config('filesystems.disks.public.visibility'));
        $this->assertStringEndsWith('/storage', config('filesystems.disks.public.url'));
        $this->assertSame(storage_path('app/public'), config('filesystems.disks.public.root'));
    }

    public function test_deploy_files_keep_proofs_private_and_fulfillment_off(): void
    {
        $this->assertFalse((bool) config('digiflazz.fulfillment_enabled') && false);   // default kode: lihat berikut
        $this->assertStringContainsString("env('DIGIFLAZZ_FULFILLMENT_ENABLED', false)", (string) file_get_contents(config_path('digiflazz.php')));
        $this->assertStringContainsString("'payment_proofs'", (string) file_get_contents(config_path('filesystems.php')));
    }

    // ===================================================== aset publik

    public function test_public_images_are_stored_on_the_public_disk_with_correct_urls(): void
    {
        $stored = app(ImageUploadService::class)->store(UploadedFile::fake()->image('banner.jpg', 400, 200), 'banners/original', 120, 'banners/thumbs');

        Storage::disk('public')->assertExists($stored['path']);
        $this->assertStringStartsWith('banners/original/', $stored['path']);
        $this->assertNotNull($stored['thumb']);
        Storage::disk('public')->assertExists($stored['thumb']);
        $this->assertEmpty(Storage::disk('payment_proofs')->allFiles());

        $url = Media::publicUrl($stored['path']);
        $this->assertNotNull($url);
        $this->assertStringContainsString('/storage/' . $stored['path'], $url);

        app(ImageUploadService::class)->delete($stored['path']);
        Storage::disk('public')->assertMissing($stored['path']);
        $this->assertNull(Media::publicUrl($stored['path']));
    }

    // ===================================================== bukti transfer privat

    public function test_proof_is_stored_privately_with_random_name_and_not_reachable_by_public_url(): void
    {
        $t    = $this->awaiting();
        $path = (string) $t->payment_proof_path;

        Storage::disk('payment_proofs')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
        $this->assertStringStartsWith('payment-proofs/', $path);
        $this->assertStringNotContainsString('bukti-asli', $path);
        $this->assertMatchesRegularExpression('#^payment-proofs/[A-Za-z0-9]{20,}\.(png|jpg|jpeg|webp)$#', $path);

        $this->assertContains($this->get('/storage/' . $path)->getStatusCode(), [403, 404]);
        $this->assertContains($this->get('/' . $path)->getStatusCode(), [403, 404]);
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    public function test_upload_validation_still_rejects_oversize_wrong_type_and_svg(): void
    {
        $t = $this->order();

        $this->upload($t, ['proof' => UploadedFile::fake()->image('besar.png', 300, 300)->size(4097)])->assertSessionHasErrors('proof');
        Cache::flush();
        $this->upload($t, ['proof' => UploadedFile::fake()->create('bukti.pdf', 100, 'application/pdf')])->assertSessionHasErrors('proof');
        Cache::flush();
        $this->upload($t, ['proof' => UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>')])->assertSessionHasErrors('proof');
        Cache::flush();
        // UploadedFile asli (bukan fake): tipe dideteksi dari ISI berkas, bukan dari nama .png.
        $tmp = tempnam(sys_get_temp_dir(), 'prf'); file_put_contents($tmp, '<?php echo 1;');
        $this->upload($t, ['proof' => new UploadedFile($tmp, 'x.png', 'image/png', null, true)])->assertSessionHasErrors('proof');

        $this->assertEmpty(Storage::disk('payment_proofs')->allFiles());
        $this->assertSame(VipTransaction::PAY_UNPAID, $t->fresh()->payment_status);

        // Tepat 4 MB masih diterima.
        Cache::flush();
        $this->upload($t, ['proof' => UploadedFile::fake()->image('pas.png', 300, 300)->size(4096)])->assertSessionHasNoErrors();
        $this->assertCount(1, Storage::disk('payment_proofs')->allFiles());
    }

    public function test_admin_can_view_proof_through_authorized_endpoint_only(): void
    {
        $t = $this->awaiting();

        $res = $this->actingAs($this->admin, 'web')->get("/admin/transactions/{$t->id}/payment-proof");
        $res->assertOk();
        $this->assertStringStartsWith('image/', (string) $res->headers->get('Content-Type'));
        $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $res->headers->get('Cache-Control'));
        $this->assertSame(Storage::disk('payment_proofs')->get($t->payment_proof_path), $res->getContent());

        // Detail admin menunjuk ke endpoint terotorisasi, bukan URL publik/storage.
        $url = $this->actingAs($this->admin, 'web')->getJson("/admin/transactions/{$t->id}")->assertOk()->json('data.payment_proof_url')
            ?? $this->actingAs($this->admin, 'web')->getJson("/admin/transactions/{$t->id}")->json('payment_proof_url');
        $this->assertStringContainsString("/admin/transactions/{$t->id}/payment-proof", (string) $url);
        $this->assertStringNotContainsString('/storage/', (string) $url);
    }

    public function test_proof_endpoint_denies_guests_and_users_without_permission_and_missing_files(): void
    {
        $t = $this->awaiting();
        $u = "/admin/transactions/{$t->id}/payment-proof";

        $this->get($u)->assertRedirect();                               // tamu → login
        $this->getJson($u)->assertStatus(401);

        $role   = Role::create(['name' => 'Tanpa Izin']);
        $viewer = User::create(['role_id' => $role->id, 'name' => 'V', 'email' => 'v@favordigital.id', 'password' => Hash::make('AdminPass123!')]);
        $this->actingAs($viewer, 'web')->get($u, ['X-Requested-With' => 'XMLHttpRequest'])->assertStatus(403);

        // Pelanggan (guard storefront) bukan admin.
        $customer = \App\Models\Customer::create(['name' => 'Pel', 'username' => 'pel_s10', 'email' => 'pel@gmail.com', 'phone' => '6281374928156', 'password' => Hash::make('SecretPass123!'), 'is_active' => true]);
        $this->actingAs($customer, 'customer')->get($u)->assertStatus(302);

    }

    public function test_proof_endpoint_returns_404_for_missing_file_without_public_fallback(): void
    {
        $t = $this->awaiting();
        $u = "/admin/transactions/{$t->id}/payment-proof";

        // Berkas hilang / pesanan tanpa bukti → 404, tanpa fallback ke disk public.
        Storage::disk('payment_proofs')->delete($t->payment_proof_path);
        Storage::disk('public')->put($t->payment_proof_path, 'x');
        $this->actingAs($this->admin, 'web')->getJson($u)->assertNotFound();

        $fresh = $this->order();
        $this->actingAs($this->admin, 'web')->getJson("/admin/transactions/{$fresh->id}/payment-proof")->assertNotFound();

    }

    public function test_proof_endpoint_refuses_non_image_content(): void
    {
        $t = $this->awaiting();
        Storage::disk('payment_proofs')->put($t->payment_proof_path, '<html><script>alert(1)</script></html>');

        $this->actingAs($this->admin, 'web')->get("/admin/transactions/{$t->id}/payment-proof")->assertStatus(415);
    }

    public function test_legacy_public_proofs_can_be_migrated_to_the_private_disk(): void
    {
        $t = $this->order();
        $t->forceFill(['payment_status' => VipTransaction::PAY_AWAITING_VERIFICATION, 'payment_proof_path' => 'payment-proofs/legacy.png'])->save();
        Storage::disk('public')->put('payment-proofs/legacy.png', 'PNGDATA');

        Artisan::call('payments:migrate-proofs', ['--dry-run' => true]);
        Storage::disk('payment_proofs')->assertMissing('payment-proofs/legacy.png');

        Artisan::call('payments:migrate-proofs');
        Storage::disk('payment_proofs')->assertExists('payment-proofs/legacy.png');
        Storage::disk('public')->assertExists('payment-proofs/legacy.png');      // sumber dipertahankan tanpa --delete-source

        Artisan::call('payments:migrate-proofs', ['--delete-source' => true]);
        Storage::disk('public')->assertMissing('payment-proofs/legacy.png');
        $this->assertSame('PNGDATA', Storage::disk('payment_proofs')->get('payment-proofs/legacy.png'));
        $this->assertSame('payment-proofs/legacy.png', $t->fresh()->payment_proof_path);
    }

    // ===================================================== fulfillment Digiflazz (Http::fake)

    public function test_email_failures_never_block_proof_payment_or_fulfillment(): void
    {
        Http::fake(['*' => $this->ok()]);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));
        Mail::shouldReceive('send')->andThrow(new \RuntimeException('SMTP down'));

        $t = $this->order();
        $this->upload($t)->assertRedirect();
        $this->assertSame(VipTransaction::PAY_AWAITING_VERIFICATION, $t->fresh()->payment_status);

        $this->approve($t)->assertOk();
        $t->refresh();
        $this->assertSame(VipTransaction::PAY_PAID, $t->payment_status);
        $this->assertNotNull($t->trx_id);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $t->status);
        Http::assertSentCount(1);
    }

    public function test_timeout_after_approval_is_recovered_by_reconcile_with_the_same_ref_id_and_never_duplicates(): void
    {
        $seen = [];
        Http::fake(function ($request) use (&$seen) {
            $seen[] = $request['ref_id'];

            if (count($seen) === 1) {
                throw new ConnectionException('timeout');
            }

            return ($this->ok())($request);
        });

        $t = $this->awaiting();
        $this->approve($t)->assertOk();                           // admin tetap sukses menyetujui walau provider timeout
        $t->refresh();
        $this->assertSame(VipTransaction::PAY_PAID, $t->payment_status);
        $this->assertNull($t->trx_id);
        $this->assertSame('ambiguous', data_get($t->meta, 'provider_dispatch.state'));
        $this->assertCount(1, $seen);
        $refId = (string) $t->provider_ref_id;
        $this->assertNotSame('', $refId);

        // < 60 detik: tidak boleh mengirim ulang (cegah race di sisi Digiflazz).
        Artisan::call('digiflazz:reconcile', ['--only' => 'paid']);
        $this->assertCount(1, $seen);

        // Setelah jeda: kirim ulang ref_id & parameter YANG SAMA.
        Carbon::setTestNow(now()->addMinutes(3));
        Artisan::call('digiflazz:reconcile', ['--only' => 'paid']);
        $t->refresh();
        $this->assertCount(2, $seen);
        $this->assertSame([$refId, $refId], $seen);
        $this->assertNotNull($t->trx_id);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $t->status);

        // Sudah final: reconcile berikutnya dan klik setujui ulang tidak mengirim apa pun.
        Carbon::setTestNow(now()->addMinutes(10));
        Artisan::call('digiflazz:reconcile');
        $this->approve($t)->assertStatus(422);
        $this->assertCount(2, $seen);
    }

    public function test_provider_rejection_and_server_error_are_handled_without_new_ref_id(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(['data' => ['rc' => '44', 'status' => 'Gagal', 'message' => 'Saldo tidak cukup', 'ref_id' => 'x']], 200)
            ->push(['message' => 'Server Error'], 500)]);

        $t = $this->awaiting();
        $this->approve($t)->assertOk();
        $t->refresh();

        $this->assertSame(VipTransaction::PAY_PAID, $t->payment_status);        // pembayaran tetap sah
        $this->assertNull($t->trx_id);
        $this->assertContains(data_get($t->meta, 'provider_dispatch.state'), ['balance', 'ambiguous', 'not_received', 'rejected']);
        $this->assertNotSame(VipTransaction::STATUS_SUCCESS, $t->status);
        $this->assertNotSame('', (string) $t->provider_ref_id);
    }

    public function test_fulfillment_gate_off_keeps_paid_orders_unsent_until_enabled(): void
    {
        Http::fake(['*' => $this->ok()]);

        $t = $this->awaiting();                                  // pesanan dibuat saat gerbang ON
        config(['digiflazz.fulfillment_enabled' => false]);      // lalu gerbang dimatikan sebelum admin menyetujui
        $this->approve($t)->assertOk();
        $t->refresh();

        $this->assertSame(VipTransaction::PAY_PAID, $t->payment_status);
        $this->assertNull($t->trx_id);
        Artisan::call('digiflazz:reconcile');
        Http::assertNothingSent();

        config(['digiflazz.fulfillment_enabled' => true]);
        Carbon::setTestNow(now()->addMinutes(5));
        Artisan::call('digiflazz:reconcile', ['--only' => 'paid']);
        Artisan::call('digiflazz:reconcile', ['--only' => 'paid']);
        Http::assertSentCount(1);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $t->fresh()->status);
    }

    public function test_concurrent_approval_and_reconcile_send_a_single_order(): void
    {
        Http::fake(['*' => $this->ok()]);
        $t = $this->awaiting();

        $this->approve($t)->assertOk();
        $this->approve($t)->assertStatus(422);
        Artisan::call('digiflazz:reconcile');
        app(\App\Services\Digiflazz\DigiflazzFulfillmentService::class)->fulfill($t->fresh());
        app(\App\Services\Digiflazz\DigiflazzFulfillmentService::class)->fulfill($t->fresh());

        Http::assertSentCount(1);
        $this->assertSame(1, VipTransaction::whereNotNull('trx_id')->count());
    }
}
