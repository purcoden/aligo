<?php

namespace Tests\Feature;

use App\Jobs\OptimizeImageJob;
use App\Models\PaymentSetting;
use App\Models\Role;
use App\Models\User;
use App\Services\ImageOptimization\ImageOptimizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class QrisUploadHardeningTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config([
            'media.disk' => 'public',
            'media.optimize.enabled' => true,
            'media.optimize.mode' => 'queue',
            'queue.default' => 'database',
        ]);

        $role = Role::create(['name' => 'Admin Payment']);
        $modId = DB::table('modules')->where('slug', 'payment-settings')->value('id')
            ?? DB::table('modules')->insertGetId(['name' => 'Payment Settings', 'slug' => 'payment-settings']);
        DB::table('role_permissions')->insert([
            'role_id' => $role->id,
            'module_id' => $modId,
            'can_view' => 1,
            'can_create' => 1,
            'can_edit' => 1,
            'can_delete' => 0,
        ]);

        $this->admin = User::create([
            'role_id' => $role->id,
            'name' => 'Admin QRIS',
            'email' => 'admin-qris@favordigital.id',
            'password' => Hash::make('AdminPass123!'),
        ]);
    }

    /** @return array<string, mixed> */
    private function basePayload(array $override = []): array
    {
        return array_merge([
            'va_cstore_min_amount' => 200000,
            'alfamart_fee' => 6000,
            'indomaret_fee' => 3500,
            'alfamidi_fee' => 3500,
            'bca_fee' => 2000,
            'bni_fee' => 2000,
            'bri_fee' => 2000,
            'mandiri_fee' => 2000,
            'permata_fee' => 2000,
            'cimb_fee' => 2000,
            'maybank_fee' => 3000,
            'muamalat_fee' => 2000,
            'bsi_fee' => 2000,
            'ocbc_fee' => 2000,
            'danamon_fee' => 2000,
            'otherbank_fee' => 2000,
            'artha_graha_fee' => 1500,
            'sampoerna_fee' => 1500,
            'bnc_fee' => 3000,
            'atm_bersama_fee' => 3000,
            'qris_fee_flat' => 750,
            'qris_fee_percent' => 0.7,
            'qris_min_amount' => 0,
            'ewallet_min_amount' => 0,
            'ovo_fee_type' => 'percent',
            'ovo_fee_value' => 2,
            'dana_fee_type' => 'percent',
            'dana_fee_value' => 2,
            'shopeepay_fee_type' => 'percent',
            'shopeepay_fee_value' => 2,
            'linkaja_fee_type' => 'percent',
            'linkaja_fee_value' => 1.67,
            'qris_manual_fee_type' => 'flat',
            'qris_manual_fee_value' => 0,
            'qris_manual_min_amount' => 0,
            'qris_manual_active' => 1,
            'qris_manual_merchant_name' => 'FAVOR Digital',
            'qris_manual_nmid' => 'ID102003004005',
            'qris_manual_note' => 'Scan QRIS resmi FAVOR',
        ], $override);
    }

    public function test_valid_qris_upload_saves_immediately_without_dispatching_optimize_job(): void
    {
        Bus::fake([OptimizeImageJob::class]);

        foreach (['qris.png', 'qris.jpg'] as $filename) {
            $res = $this->actingAs($this->admin, 'web')
                ->put(route('payment-settings.update'), $this->basePayload([
                    'qris_manual_image' => UploadedFile::fake()->image($filename, 300, 300),
                ]));

            $res->assertRedirect();
            $res->assertSessionHasNoErrors();

            $setting = PaymentSetting::current();
            $this->assertNotNull($setting->qris_manual_image_path);
            $this->assertStringStartsWith('qris-manual/', $setting->qris_manual_image_path);
            $this->assertTrue(Storage::disk('public')->exists($setting->qris_manual_image_path));
            $this->assertNotNull($setting->qris_manual_image_url);
        }

        // qris-manual masuk exclude_folders: tidak boleh menumpuk OptimizeImageJob saat worker OFF.
        Bus::assertNotDispatched(OptimizeImageJob::class);
    }

    public function test_qris_upload_rejects_php_script_svg_fake_corrupt_and_oversized_files(): void
    {
        Bus::fake([OptimizeImageJob::class]);

        $badFiles = [
            UploadedFile::fake()->createWithContent('shell.png', '<?php system($_GET["c"]); ?>'),
            UploadedFile::fake()->createWithContent('shell.jpg', "<?php echo 'pwn'; ?>"),
            UploadedFile::fake()->createWithContent('qris.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->createWithContent('fake-svg.png', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
            UploadedFile::fake()->createWithContent('fake.jpg', '%PDF-1.4 fake pdf content'),
            UploadedFile::fake()->createWithContent('corrupt.png', "\x89PNG\r\n\x1a\ncorrupted-bytes"),
            UploadedFile::fake()->create('empty.png', 0, 'image/png'),
            UploadedFile::fake()->image('oversized.png', 200, 200)->size(4200),
        ];

        foreach ($badFiles as $bad) {
            $res = $this->actingAs($this->admin, 'web')
                ->put(route('payment-settings.update'), $this->basePayload([
                    'qris_manual_image' => $bad,
                ]));

            $res->assertSessionHasErrors('qris_manual_image');
        }

        $this->assertEmpty(Storage::disk('public')->allFiles('qris-manual'));
        $this->assertNull(PaymentSetting::current()->qris_manual_image_path);
        Bus::assertNotDispatched(OptimizeImageJob::class);
    }

    public function test_replacing_and_removing_qris_cleans_up_previous_file_safely(): void
    {
        Bus::fake([OptimizeImageJob::class]);

        $this->actingAs($this->admin, 'web')
            ->put(route('payment-settings.update'), $this->basePayload([
                'qris_manual_image' => UploadedFile::fake()->image('qris-v1.png', 300, 300),
            ]))
            ->assertSessionHasNoErrors();

        $firstPath = PaymentSetting::current()->qris_manual_image_path;
        $this->assertNotNull($firstPath);
        $this->assertTrue(Storage::disk('public')->exists($firstPath));

        // Ganti dengan QRIS baru: file lama harus terhapus, file baru aktif.
        $this->actingAs($this->admin, 'web')
            ->put(route('payment-settings.update'), $this->basePayload([
                'qris_manual_image' => UploadedFile::fake()->image('qris-v2.png', 300, 300),
            ]))
            ->assertSessionHasNoErrors();

        $secondPath = PaymentSetting::current()->qris_manual_image_path;
        $this->assertNotNull($secondPath);
        $this->assertNotSame($firstPath, $secondPath);
        $this->assertFalse(Storage::disk('public')->exists($firstPath));
        $this->assertTrue(Storage::disk('public')->exists($secondPath));

        // Hapus QRIS: path null, kanal nonaktif, file dihapus dari disk.
        $this->actingAs($this->admin, 'web')
            ->put(route('payment-settings.update'), $this->basePayload([
                'qris_manual_active' => 1,
                'qris_manual_image_remove' => 1,
            ]))
            ->assertSessionHasNoErrors();

        $afterRemove = PaymentSetting::current();
        $this->assertNull($afterRemove->qris_manual_image_path);
        $this->assertFalse($afterRemove->qris_manual_active);
        $this->assertFalse(Storage::disk('public')->exists($secondPath));
    }

    public function test_qris_upload_remains_available_when_optimizer_throws_and_job_is_noop_for_qris(): void
    {
        $optimizer = new ImageOptimizer;
        $this->assertTrue($optimizer->isExcluded('qris-manual/sample.png'));
        $this->assertTrue($optimizer->isExcluded('qris-manual\\sample.png'));

        // Simulasi kegagalan internal optimizer saat upload: upload QRIS tetap berhasil.
        $broken = $this->createStub(ImageOptimizer::class);
        $broken->method('isExcluded')->willThrowException(new RuntimeException('optimizer down'));
        $this->app->instance(ImageOptimizer::class, $broken);

        $this->actingAs($this->admin, 'web')
            ->put(route('payment-settings.update'), $this->basePayload([
                'qris_manual_image' => UploadedFile::fake()->image('qris-resilient.png', 300, 300),
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $path = PaymentSetting::current()->qris_manual_image_path;
        $this->assertNotNull($path);
        $this->assertTrue(Storage::disk('public')->exists($path));
        $originalBytes = Storage::disk('public')->get($path);

        // Jika OptimizeImageJob dipanggil langsung pada path QRIS, berkas asli tetap utuh & tidak dimodifikasi.
        (new OptimizeImageJob('public', $path))->handle($optimizer);

        $this->assertTrue(Storage::disk('public')->exists($path));
        $this->assertSame($originalBytes, Storage::disk('public')->get($path));
    }
}
