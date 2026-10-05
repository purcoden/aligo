<?php

namespace Tests\Feature;

use App\Services\ImageUploadService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Unggahan BARU harus langsung ke R2 (disk 'r2_public'), dengan folder
 * original/thumbs terpisah (bukan '{folder}/thumb' seperti struktur lama) —
 * lihat config/media.php dan config/storage_paths.php.
 */
class ImageUploadServiceR2Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!extension_loaded('gd')) {
            $this->markTestSkipped('Ekstensi GD tidak terpasang.');
        }

        Storage::fake('r2_public');
        Storage::fake('public');
    }

    public function test_new_upload_is_written_to_r2_public_disk_not_local(): void
    {
        $file = UploadedFile::fake()->image('banner.jpg', 1974, 797)->size(500);

        $stored = (new ImageUploadService())->store($file, 'banners/original', 480, 'banners/thumbs');

        Storage::disk('r2_public')->assertExists($stored['path']);
        Storage::disk('public')->assertMissing($stored['path']);
    }

    public function test_main_image_and_thumb_land_in_separate_sibling_folders(): void
    {
        $file = UploadedFile::fake()->image('banner.jpg', 1974, 797)->size(500);

        $stored = (new ImageUploadService())->store($file, 'banners/original', 480, 'banners/thumbs');

        $this->assertStringStartsWith('banners/original/', $stored['path']);
        $this->assertStringStartsWith('banners/thumbs/', $stored['thumb']);
    }

    public function test_delete_removes_from_r2_public_by_default(): void
    {
        Storage::disk('r2_public')->put('banners/original/x.webp', 'isi');

        (new ImageUploadService())->delete('banners/original/x.webp');

        Storage::disk('r2_public')->assertMissing('banners/original/x.webp');
    }

    public function test_delete_from_disk_can_target_a_specific_disk(): void
    {
        Storage::fake('r2_private');
        Storage::disk('r2_private')->put('payment-proofs/x.jpg', 'isi');

        (new ImageUploadService())->deleteFromDisk('r2_private', 'payment-proofs/x.jpg');

        Storage::disk('r2_private')->assertMissing('payment-proofs/x.jpg');
    }
}
