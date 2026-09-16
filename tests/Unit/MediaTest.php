<?php

namespace Tests\Unit;

use App\Support\Media;
use Tests\TestCase;

class MediaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Murni config-driven string building (Storage::disk('r2_public')->url()
        // tidak pernah memanggil jaringan untuk ini) — tidak butuh kredensial
        // R2 sungguhan, cukup config lengkap supaya disk-nya bisa di-resolve.
        config([
            'filesystems.disks.r2_public.key'      => 'fake-key',
            'filesystems.disks.r2_public.secret'   => 'fake-secret',
            'filesystems.disks.r2_public.region'   => 'auto',
            'filesystems.disks.r2_public.bucket'   => 'aligo-assets',
            'filesystems.disks.r2_public.endpoint' => 'https://fake.r2.cloudflarestorage.com',
            'filesystems.disks.r2_public.url'      => 'https://image.aligo.id',
        ]);
    }

    public function test_builds_url_from_configured_r2_public_url(): void
    {
        $url = Media::publicUrl('banners/original/x.webp');

        $this->assertSame('https://image.aligo.id/banners/original/x.webp', $url);
    }

    public function test_returns_null_for_null_or_empty_path(): void
    {
        $this->assertNull(Media::publicUrl(null));
        $this->assertNull(Media::publicUrl(''));
    }

    /**
     * Media hanya boleh punya SATU method publik, dan itu untuk disk publik.
     * Regresi paling berbahaya di sini adalah seseorang menambahkan method
     * baru di class ini yang diam-diam memakai 'r2_private' — dicek lewat
     * reflection (bukan cocok-teks source) supaya tidak salah tangkap
     * penyebutan 'r2_private' di komentar/docblock.
     */
    public function test_only_exposes_the_public_disk_url_method(): void
    {
        $methods = (new \ReflectionClass(Media::class))->getMethods(\ReflectionMethod::IS_PUBLIC | \ReflectionMethod::IS_STATIC);

        $this->assertCount(1, $methods);
        $this->assertSame('publicUrl', $methods[0]->getName());
    }
}
