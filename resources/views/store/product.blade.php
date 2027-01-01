@extends('store.layouts.app', ['page' => 'home', 'bodyClass' => 'pp-has-sticky-cta tgz-product'])

@php
    // Intent halaman ini transaksional ("top up/beli X"). Kata kerja mengikuti jenis
    // produk; tidak diulang bila nama produk sudah memuatnya. Semua angka di
    // description berasal dari payload server (jumlah nominal tersedia & harga terendah).
    $seoIsGame = str_contains(mb_strtolower((string) $detail['kindLabel']), 'game');
    // Judul SEO = lapisan tampilan (config/seo_titles.php); nama provider, label katalog, slug, dan SKU tidak berubah.
    $seoName = \App\Support\SeoTitle::name($category->name, $category->label, $seoIsGame);

    $seoItems = collect($detail['categories'] ?? [])
        ->flatMap(fn ($group) => $group['items'] ?? [])
        ->reject(fn ($item) => ! empty($item['outOfStock'] ?? $item['soldOut']));
    $seoPrices = $seoItems->pluck('price')->filter(fn ($v) => is_numeric($v) && $v > 0);
    $seoMin = $seoPrices->min();
    $seoMax = $seoPrices->max();

    // Tanpa klaim "murah/termurah": tidak ada data banding harga yang bisa dibuktikan.
    // "Harga" menjawab intent (cek harga nominal), "Otomatis" fakta layanan.
    $seoTitle = \App\Support\SeoTitle::limit($seoName, 52) . ' — Daftar Harga | ALIGO';
    $seoCurrency = \App\Support\SeoTitle::currency($category->name, $category->label);
    $seoHasPrice = $seoItems->count() > 0 && $seoMin;
    $seoPriceText = $seoHasPrice
        ? $seoItems->count() . ' pilihan nominal mulai Rp' . number_format($seoMin, 0, ',', '.') . '.'
        : '';
    $seoDescription = $seoName . ' di ALIGO'
        . ($seoCurrency ? ': ' . $seoCurrency . '.' . ($seoHasPrice ? ' ' . $seoPriceText : '') : ($seoHasPrice ? ': ' . $seoPriceText : '.'))
        . ' Proses otomatis 24 jam tanpa login, bayar QRIS, e-wallet & VA.';
@endphp

@section('title', $seoTitle)
@section('description', Str::limit($seoDescription, 150))
@section('canonical', route('storefront.product', $category->slug))
@section('og_image', $detail['image'])

@php
    $assetVer = static fn (string $path) => is_file($p = public_path($path)) ? '?v=' . filemtime($p) : '';
    $seoProductCopy = \App\Support\ProductCopy::forSlug((string) $category->slug);
    $seoProductFaqs = is_array($seoProductCopy['faq'] ?? null) ? $seoProductCopy['faq'] : [];
    $seoRawBrand = trim((string) ($category->publisher ?: $category->label ?: $category->name));
    $seoCleanBrand = \App\Support\ServiceLabel::cleanInternationalDisplayName($seoRawBrand, true);
    $seoBrandName = $seoCleanBrand === mb_strtoupper($seoCleanBrand, 'UTF-8') && mb_strlen($seoCleanBrand) > 4
        ? mb_convert_case(mb_strtolower($seoCleanBrand, 'UTF-8'), MB_CASE_TITLE, 'UTF-8')
        : $seoCleanBrand;
    $seoCountryNames = [
        'ID' => 'Indonesia',
        'MY' => 'Malaysia',
        'SG' => 'Singapore',
        'TH' => 'Thailand',
        'JP' => 'Japan',
        'KR' => 'South Korea',
        'PH' => 'Philippines',
        'VN' => 'Vietnam',
        'BR' => 'Brazil',
        'US' => 'United States',
        'TR' => 'Turkey',
        'CN' => 'China',
        'HK' => 'Hong Kong',
        'TW' => 'Taiwan',
    ];
    $seoCode = strtoupper((string) ($category->country_code ?: 'ID'));
    $seoAreaServed = $seoCode === 'GLOBAL'
        ? 'Global'
        : ['@type' => 'Country', 'name' => $seoCountryNames[$seoCode] ?? $seoCode];
@endphp

@push('head')
    {{-- Product + AggregateOffer dari data server yang sama dengan panel pembelian.
         Tanpa rating/ulasan (tidak ada datanya). Availability hanya InStock bila
         ada nominal tersedia; selain itu blok ini tidak dirender. --}}
    @if ($seoItems->isNotEmpty() && $seoMin)
        <script type="application/ld+json">
            {!! json_encode(array_filter([
                '@@context' => 'https://schema.org',
                '@type' => 'Product',
                '@id' => route('storefront.product', $category->slug) . '#product',
                'name' => $seoName,
                'description' => Str::limit($seoDescription, 300),
                'image' => $detail['image'],
                'url' => route('storefront.product', $category->slug),
                'category' => $detail['kindLabel'],
                'brand' => $seoBrandName !== '' ? ['@type' => 'Brand', 'name' => $seoBrandName] : null,
                'offers' => [
                    '@type' => 'AggregateOffer',
                    'priceCurrency' => 'IDR',
                    'lowPrice' => (string) (int) $seoMin,
                    'highPrice' => (string) (int) $seoMax,
                    'offerCount' => $seoItems->count(),
                    'availability' => 'https://schema.org/InStock',
                    'areaServed' => $seoAreaServed,
                    'seller' => ['@type' => 'Organization', '@id' => route('storefront.home') . '#organization', 'name' => config('storefront.brand')],
                ],
            ]), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
        </script>
    @endif
    @if ($seoProductFaqs !== [])
        <script type="application/ld+json">
            {!! json_encode([
                '@@context' => 'https://schema.org',
                '@type' => 'FAQPage',
                'mainEntity' => array_map(fn ($qa) => [
                    '@type' => 'Question',
                    'name' => $qa[0],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $qa[1]],
                ], $seoProductFaqs),
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
        </script>
    @endif
    <script type="application/ld+json">
        {!! json_encode([
            '@@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                [
                    '@type' => 'ListItem',
                    'position' => 1,
                    'name' => 'Beranda',
                    'item' => route('storefront.home'),
                ],
                [
                    '@type' => 'ListItem',
                    'position' => 2,
                    'name' => $seoName,
                    'item' => route('storefront.product', $category->slug),
                ],
            ],
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
    <link rel="stylesheet" href="{{ asset('assets/css/payment.css') }}{{ $assetVer('assets/css/payment.css') }}">
    <link rel="stylesheet" href="{{ asset('css/topupgamez-product.css') }}{{ $assetVer('css/topupgamez-product.css') }}">
@endpush

@section('content')
    <main class="ag-main">
        @include('store.partials.product-detail', ['category' => $category, 'detail' => $detail])
    </main>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/purchase-panel.js') }}{{ $assetVer('assets/js/purchase-panel.js') }}"></script>
@endpush
