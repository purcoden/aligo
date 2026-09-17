<?php

namespace App\Http\Controllers;

use App\Services\Seo\SitemapGenerator;
use Illuminate\Http\Response;
use Illuminate\View\View;

class SeoSettingController extends Controller
{
    public function index(SitemapGenerator $generator): View
    {
        return view('seo.index', [
            'baseUrl'  => $generator->baseUrl(),
            'isSecure' => $generator->isSecure(),
            'stats'    => $generator->stats(),
        ]);
    }

    public function sitemap(SitemapGenerator $generator): Response
    {
        return $this->download($generator->sitemap(), 'sitemap.xml', 'application/xml');
    }

    public function robots(SitemapGenerator $generator): Response
    {
        return $this->download($generator->robots(), 'robots.txt', 'text/plain');
    }

    private function download(string $content, string $filename, string $mime): Response
    {
        return response($content, 200, [
            'Content-Type'        => "{$mime}; charset=UTF-8",
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control'       => 'no-store',
        ]);
    }
}
