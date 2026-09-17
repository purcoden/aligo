<?php

namespace App\Console\Commands;

use App\Services\Seo\SitemapGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class GenerateSitemap extends Command
{
    protected $signature = 'seo:generate {--url= : Base URL, default APP_URL}';

    protected $description = 'Tulis public/sitemap.xml dan public/robots.txt';

    public function handle(): int
    {
        $generator = new SitemapGenerator($this->option('url'));

        if (! $generator->isSecure()) {
            $this->error("Base URL harus https: {$generator->baseUrl()}");
            return self::FAILURE;
        }

        foreach (['sitemap.xml' => $generator->sitemap(), 'robots.txt' => $generator->robots()] as $file => $content) {
            $path = public_path($file);
            File::put("{$path}.tmp", $content);
            File::move("{$path}.tmp", $path);
        }

        $this->info("{$generator->stats()['total']} URL ditulis ke public/sitemap.xml, robots.txt diperbarui");

        return self::SUCCESS;
    }
}
