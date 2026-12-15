<?php

namespace Tests\Unit;

use App\Support\Media;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config(['media.disk' => 'public']);
    }

    public function test_builds_url_from_local_public_storage_disk(): void
    {
        Storage::disk('public')->put('banners/original/x.webp', 'img');

        $url = Media::publicUrl('banners/original/x.webp');

        $this->assertNotNull($url);
        $this->assertStringEndsWith('/storage/banners/original/x.webp', $url);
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
