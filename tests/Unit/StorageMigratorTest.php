<?php

namespace Tests\Unit;

use App\Support\StorageMigrator;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StorageMigratorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('r2_public');
        Storage::fake('r2_private');
    }

    public function test_copies_file_from_source_to_target_when_missing(): void
    {
        Storage::disk('public')->put('banners/uuid.webp', 'isi-gambar');

        $result = StorageMigrator::ensureCopied('public', 'banners/uuid.webp', 'r2_public', 'banners/original/uuid.webp');

        $this->assertSame(StorageMigrator::COPIED, $result);
        Storage::disk('r2_public')->assertExists('banners/original/uuid.webp');
        $this->assertSame('isi-gambar', Storage::disk('r2_public')->get('banners/original/uuid.webp'));

        // Sumber TIDAK PERNAH dihapus.
        Storage::disk('public')->assertExists('banners/uuid.webp');
    }

    public function test_is_idempotent_when_target_already_exists(): void
    {
        Storage::disk('public')->put('banners/uuid.webp', 'isi-lama');
        Storage::disk('r2_public')->put('banners/original/uuid.webp', 'isi-sudah-ada');

        $result = StorageMigrator::ensureCopied('public', 'banners/uuid.webp', 'r2_public', 'banners/original/uuid.webp');

        $this->assertSame(StorageMigrator::ALREADY_PRESENT, $result);
        // Isi yang sudah ada di R2 tidak boleh tertimpa oleh isi sumber lama.
        $this->assertSame('isi-sudah-ada', Storage::disk('r2_public')->get('banners/original/uuid.webp'));
    }

    public function test_reports_missing_source_without_throwing(): void
    {
        $result = StorageMigrator::ensureCopied('public', 'banners/tidak-ada.webp', 'r2_public', 'banners/original/tidak-ada.webp');

        $this->assertSame(StorageMigrator::MISSING_SOURCE, $result);
        Storage::disk('r2_public')->assertMissing('banners/original/tidak-ada.webp');
    }

    public function test_dry_run_never_writes_to_target(): void
    {
        Storage::disk('public')->put('banners/uuid.webp', 'isi-gambar');

        $result = StorageMigrator::ensureCopied('public', 'banners/uuid.webp', 'r2_public', 'banners/original/uuid.webp', dryRun: true);

        $this->assertSame(StorageMigrator::COPIED, $result);
        Storage::disk('r2_public')->assertMissing('banners/original/uuid.webp');
    }

    public function test_private_disk_target_works_the_same_way(): void
    {
        Storage::disk('public')->put('payment-proofs/bukti.jpg', 'isi-bukti');

        $result = StorageMigrator::ensureCopied('public', 'payment-proofs/bukti.jpg', 'r2_private', 'payment-proofs/bukti.jpg');

        $this->assertSame(StorageMigrator::COPIED, $result);
        Storage::disk('r2_private')->assertExists('payment-proofs/bukti.jpg');
    }
}
