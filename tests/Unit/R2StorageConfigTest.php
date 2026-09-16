<?php

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Regresi konfigurasi paling penting di seluruh migrasi R2: bucket privat
 * (bukti transfer) tidak boleh pernah kebobolan config 'url', dan payment
 * proof tidak boleh terdaftar sebagai entity di disk publik.
 */
class R2StorageConfigTest extends TestCase
{
    public function test_r2_private_disk_has_no_public_url_configured(): void
    {
        $this->assertArrayNotHasKey('url', config('filesystems.disks.r2_private'));
    }

    public function test_r2_private_disk_visibility_is_private(): void
    {
        $this->assertSame('private', config('filesystems.disks.r2_private.visibility'));
    }

    public function test_r2_public_disk_visibility_is_public(): void
    {
        $this->assertSame('public', config('filesystems.disks.r2_public.visibility'));
    }

    public function test_payment_proof_entity_is_mapped_to_the_private_disk(): void
    {
        $this->assertSame('r2_private', config('storage_paths.payment_proof.disk'));
    }

    public function test_no_other_entity_uses_the_private_disk(): void
    {
        foreach (config('storage_paths') as $key => $spec) {
            if ($key === 'payment_proof') {
                continue;
            }

            $this->assertNotSame(
                'r2_private',
                $spec['disk'],
                "Entity '{$key}' seharusnya tidak memakai disk privat — hanya payment_proof yang boleh."
            );
        }
    }

    public function test_every_storage_paths_entity_has_the_required_shape(): void
    {
        foreach (config('storage_paths') as $key => $spec) {
            $this->assertArrayHasKey('model', $spec, "{$key}: 'model' hilang");
            $this->assertArrayHasKey('table', $spec, "{$key}: 'table' hilang");
            $this->assertArrayHasKey('disk', $spec, "{$key}: 'disk' hilang");
            $this->assertArrayHasKey('columns', $spec, "{$key}: 'columns' hilang");
            $this->assertNotEmpty($spec['columns'], "{$key}: 'columns' kosong");

            foreach ($spec['columns'] as $column => $map) {
                $this->assertArrayHasKey('old_prefix', $map, "{$key}.{$column}: 'old_prefix' hilang");
                $this->assertArrayHasKey('new_prefix', $map, "{$key}.{$column}: 'new_prefix' hilang");
            }
        }
    }

    /**
     * Kredensial publik & privat WAJIB dari env var yang berbeda, dan TIDAK
     * BOLEH ada fallback dari satu ke yang lain (mis. env('R2_PRIVATE_...',
     * env('R2_PUBLIC_...'))). Dicek dari kode SUMBER config (bukan nilai
     * config('...') hasil resolve) karena di lingkungan test ini kedua env
     * var itu sama-sama kosong — membandingkan hasil resolve-nya (null ===
     * null) tidak akan pernah menangkap regresi "kredensial disatukan lagi".
     *
     * Regex dibatasi ke baris kode 'key' => env(...) / 'secret' => env(...)
     * per blok disk (bukan blok komentar) supaya tidak salah tangkap
     * penyebutan nama var di prosa dokumentasi.
     */
    public function test_public_and_private_disk_credentials_use_independent_env_vars_with_no_fallback(): void
    {
        $source = (string) file_get_contents(config_path('filesystems.php'));

        preg_match("/'r2_public' => \[(.*?)\n {8}\],/s", $source, $publicBlock);
        preg_match("/'r2_private' => \[(.*?)\n {8}\],/s", $source, $privateBlock);

        $this->assertNotEmpty($publicBlock, "Blok disk 'r2_public' tidak ditemukan di config/filesystems.php");
        $this->assertNotEmpty($privateBlock, "Blok disk 'r2_private' tidak ditemukan di config/filesystems.php");

        $publicKeyLine  = $this->extractCodeLine($publicBlock[1], 'key');
        $privateKeyLine = $this->extractCodeLine($privateBlock[1], 'key');

        $this->assertStringContainsString('R2_PUBLIC_ACCESS_KEY_ID', $publicKeyLine);
        $this->assertStringContainsString('R2_PRIVATE_ACCESS_KEY_ID', $privateKeyLine);

        // Tidak boleh saling menyebut env var milik disk lain sebagai fallback.
        $this->assertStringNotContainsString('R2_PRIVATE_ACCESS_KEY_ID', $publicKeyLine);
        $this->assertStringNotContainsString('R2_PUBLIC_ACCESS_KEY_ID', $privateKeyLine);

        $publicSecretLine  = $this->extractCodeLine($publicBlock[1], 'secret');
        $privateSecretLine = $this->extractCodeLine($privateBlock[1], 'secret');

        $this->assertStringContainsString('R2_PUBLIC_SECRET_ACCESS_KEY', $publicSecretLine);
        $this->assertStringContainsString('R2_PRIVATE_SECRET_ACCESS_KEY', $privateSecretLine);
        $this->assertStringNotContainsString('R2_PRIVATE_SECRET_ACCESS_KEY', $publicSecretLine);
        $this->assertStringNotContainsString('R2_PUBLIC_SECRET_ACCESS_KEY', $privateSecretLine);
    }

    /** Ambil baris kode PHP (bukan komentar) "'$field' => ..." dari isi satu blok array disk. */
    private function extractCodeLine(string $block, string $field): string
    {
        $codeOnly = preg_replace('#/\*.*?\*/#s', '', $block) ?? $block;

        preg_match("/'" . preg_quote($field, '/') . "'\s*=>\s*[^,\n]+/", $codeOnly, $match);

        return $match[0] ?? '';
    }
}
