<?php

namespace App\Console\Commands;

use App\Services\Seo\SitemapGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class GenerateSitemap extends Command
{
    protected $signature = 'seo:generate
        {--url= : Base URL, default APP_URL}
        {--if-dirty : Hanya jalan bila admin mengubah status produk/artikel sejak terakhir kali}';

    protected $description = 'Tulis public/sitemap.xml dan public/robots.txt (hanya bila isinya berubah)';

    public function handle(): int
    {
        if ($this->option('if-dirty') && ! SitemapGenerator::isDirty()) {
            return self::SUCCESS;
        }

        $generator = new SitemapGenerator($this->option('url'));

        if (! $generator->isSecure()) {
            $this->error("Base URL harus https: {$generator->baseUrl()}");
            return self::FAILURE;
        }

        // Dibersihkan SEBELUM menulis: perubahan yang masuk saat proses berjalan
        // menyalakan penanda lagi dan ditangkap proses berikutnya.
        SitemapGenerator::clearDirty();

        try {
            $changed = $generator->write();
        } catch (\RuntimeException $e) {
            Log::warning('seo:generate gagal menulis berkas publik', [
                'message' => $e->getMessage(),
                'dir'     => public_path(),
            ]);
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $total = $generator->stats()['total'];
        $this->info(($changed['sitemap'] || $changed['robots'])
            ? "{$total} URL ditulis ke public/sitemap.xml, robots.txt " . ($changed['robots'] ? 'diperbarui' : 'tidak berubah')
            : "{$total} URL, sitemap.xml dan robots.txt tidak berubah");

        return self::SUCCESS;
    }
}
