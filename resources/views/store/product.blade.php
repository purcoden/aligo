@extends('store.layouts.app', ['page' => 'home', 'bodyClass' => 'pp-has-sticky-cta'])

@php
    // Intent halaman ini transaksional ("top up/beli X"). Kata kerja mengikuti jenis
    // produk; tidak diulang bila nama produk sudah memuatnya. Semua angka di
    // description berasal dari payload server (jumlah nominal tersedia & harga terendah).
    $seoLabel = $category->label;
    $seoIsGame = str_contains(mb_strtolower((string) $detail['kindLabel']), 'game');
    $seoVerb = preg_match('/^(top ?up|beli|voucher)/i', $seoLabel) ? '' : ($seoIsGame ? 'Top Up ' : 'Beli ');
    $seoName = $seoVerb . $seoLabel;

    $seoItems = collect($detail['categories'] ?? [])
        ->flatMap(fn ($group) => $group['items'] ?? [])
        ->reject(fn ($item) => ! empty($item['soldOut']));
    $seoPrices = $seoItems->pluck('price')->filter(fn ($v) => is_numeric($v) && $v > 0);
    $seoMin = $seoPrices->min();
    $seoMax = $seoPrices->max();

    // Tanpa klaim "murah/termurah": tidak ada data banding harga yang bisa dibuktikan.
    // "Harga" menjawab intent (cek harga nominal), "Otomatis" fakta layanan.
    $seoTitle = Str::limit($seoName, 34, '') . ' — Harga & Pembelian Otomatis | ALIGO';
    $seoDescription = $seoName . ' di ALIGO'
        . ($seoItems->count() > 0 && $seoMin ? ': ' . $seoItems->count() . ' pilihan nominal mulai Rp' . number_format($seoMin, 0, ',', '.') . '.' : '.')
        . ' Pesanan diproses otomatis, layanan 24 jam, bayar via QRIS, e-wallet, atau virtual account.';
@endphp

@section('title', $seoTitle)
@section('description', Str::limit($seoDescription, 158))
@section('canonical', route('storefront.product', $category->slug))
@section('og_image', $detail['image'])

@php
    $assetVer = static fn (string $path) => is_file($p = public_path($path)) ? '?v=' . filemtime($p) : '';
@endphp

@push('head')
    {{-- Product + AggregateOffer dari data server yang sama dengan panel pembelian.
         Tanpa rating/ulasan (tidak ada datanya). Availability hanya InStock bila
         ada nominal tersedia; selain itu blok ini tidak dirender. --}}
    @if ($seoItems->isNotEmpty() && $seoMin)
        <script type="application/ld+json">
            {!! json_encode(array_filter([
                '@context' => 'https://schema.org',
                '@type' => 'Product',
                '@id' => route('storefront.product', $category->slug) . '#product',
                'name' => $seoName,
                'description' => Str::limit($seoDescription, 300),
                'image' => $detail['image'],
                'url' => route('storefront.product', $category->slug),
                'category' => $detail['kindLabel'],
                'offers' => [
                    '@type' => 'AggregateOffer',
                    'priceCurrency' => 'IDR',
                    'lowPrice' => (string) (int) $seoMin,
                    'highPrice' => (string) (int) $seoMax,
                    'offerCount' => $seoItems->count(),
                    'availability' => 'https://schema.org/InStock',
                    'seller' => ['@type' => 'Organization', '@id' => route('storefront.home') . '#organization', 'name' => config('storefront.brand')],
                ],
            ]), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
        </script>
    @endif
    <link rel="stylesheet" href="{{ asset('assets/css/flash-sale.css') }}?v={{ @filemtime(public_path('assets/css/flash-sale.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/payment.css') }}{{ $assetVer('assets/css/payment.css') }}">
@endpush

@section('content')
    <main class="ag-main">

        <section class="product-hero">
            <div class="product-hero__banner">
                {{-- Satu banner global untuk semua produk & semua device
                     (2400x600, 4:1). Tinggi banner diatur di CSS (224px mobile/
                     340px desktop), gambar object-fit: cover di tengah, tanpa
                     stretch & tanpa letterbox. --}}
                <img class="product-hero__banner-img"
                     src="{{ asset('assets/images/product-hero.webp') }}{{ $assetVer('assets/images/product-hero.webp') }}"
                     width="2400" height="600"
                     alt="ALIGO Topup — Mau topup murah? Di ALIGO Topup aja"
                     fetchpriority="high" decoding="async">
            </div>
            <div class="ag-shell product-hero__inner">
                <div class="product-hero__avatar">
                    <img src="{{ $detail['image'] }}" alt="{{ $category->label }}">
                </div>
                <div class="product-hero__meta">
                    <h1 class="product-hero__title">{{ $category->label }}</h1>
                    <p class="product-hero__publisher">{{ $category->subtitle }}</p>
                    <div class="product-hero__badges">
                        <span class="product-hero__badge"><x-ag-icon name="bolt" />Proses otomatis</span>
                        <span class="product-hero__badge"><x-ag-icon name="headset" />Bantuan 24 jam</span>
                        <span class="product-hero__badge"><x-ag-icon name="shield" />Pembayaran aman</span>
                    </div>
                </div>
            </div>
        </section>

        {{-- Dibaca purchase-panel.js. Harga, batas jumlah, dan daftar layanan
             yang boleh dipesan seluruhnya berasal dari server.

             JSON_HEX_TAG wajib: nama & keterangan layanan berasal dari API
             provider, dan tanpa itu string berisi "</script>" akan menutup
             blok ini lebih awal. --}}
        <script type="application/json" id="product-data">
            {!! json_encode($detail, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
        </script>

        <div class="product-panel" data-js="purchase-panel">

            <div class="pp-toast" data-role="pp-toast" hidden>
                <x-ag-icon name="info" />
                <span data-role="pp-toast-text"></span>
            </div>

            <div class="pp-tabs" data-role="pp-tabs">
                <button type="button" class="pp-tab is-active" data-role="pp-tab-transaksi" data-tab="transaksi">Transaksi</button>
                <button type="button" class="pp-tab" data-role="pp-tab-keterangan" data-tab="keterangan">Keterangan</button>
            </div>

            <div class="pp-grid">
                <div class="pp-main" data-role="pp-transaksi-col">
                    {{-- Isi kelima kotak ini dirender purchase-panel.js dari
                         #product-data, termasuk step "Metode Pembayaran":
                         kanal (VA/cstore/QRIS/e-wallet/transfer manual) dipilih
                         DI SINI, sebelum checkout (lihat kepala purchase-panel.js). --}}
                    <div class="pp-step" data-role="pp-account-step"></div>
                    <div class="pp-step" data-role="pp-nominal-step"></div>
                    <div class="pp-step" data-role="pp-quantity-step" hidden></div>
                    <div class="pp-step" data-role="pp-payment-step"></div>
                    <div class="pp-step" data-role="pp-contact-step"></div>

                    <div class="pp-desktop-only">
                        @include('store.partials.product-description', ['detail' => $detail])
                    </div>
                </div>

                <div class="pp-keterangan" data-role="pp-keterangan-col" hidden>
                    @include('store.partials.product-help')
                    @include('store.partials.product-description', ['detail' => $detail])
                </div>

                <div class="pp-sidebar" data-role="pp-sidebar">
                    <div class="pp-desktop-only">
                        @include('store.partials.product-help')
                    </div>

                    <div class="pp-order-summary" data-role="pp-order-summary">
                        <span data-role="pp-order-summary-empty">Belum ada item produk yang dipilih.</span>
                    </div>

                    {{-- Satu CTA yang isinya berubah menurut state pilihan nominal
                         (purchase-panel.js: renderStickyCta). Di <1024px `.pp-cta`
                         adalah elemen sticky-nya (storefront.css bagian R); di
                         >=1024px `.pp-cta` display:contents — tombol tetap mengalir
                         di sidebar sticky seperti sebelumnya dan `.pp-cta__summary`
                         disembunyikan. Tombol & listener checkout TIDAK diduplikasi:
                         tetap satu [data-role="pp-order-button"]. --}}
                    <div class="pp-cta" data-role="pp-cta" data-state="empty">
                        <div class="pp-cta__summary" data-role="pp-cta-summary" aria-live="polite"></div>
                        <button type="button" class="pp-order-btn" data-role="pp-order-button">
                            <x-ag-icon name="coins" />
                            <span class="pp-order-btn__label" data-role="pp-order-button-label">Pilih Nominal Top Up</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </main>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/purchase-panel.js') }}{{ $assetVer('assets/js/purchase-panel.js') }}"></script>
@endpush
