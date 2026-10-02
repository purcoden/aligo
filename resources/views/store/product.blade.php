@extends('store.layouts.app', ['page' => 'home', 'bodyClass' => 'pp-has-sticky-cta'])

@section('title', $category->label . ' — ' . $detail['kindLabel'] . ' Termurah | ALIGO')
@section('description', 'Beli ' . $category->label . ' di ALIGO. Proses otomatis, harga bersaing, buka 24 jam dengan metode pembayaran terlengkap di Indonesia.')
@section('canonical', route('storefront.product', $category->slug))

@php
    // ?v=mtime supaya deploy baru langsung kepakai di browser/CDN pengunjung
    // — dua berkas ini paling sering berubah (metode pembayaran) tapi
    // sebelumnya TANPA cache-busting sama sekali, beda dari bundle dist di
    // layouts/app.blade.php yang sudah pakai pola ini. Tanpa versi, browser
    // yang sudah menyimpan salinan lama bisa terus memakainya walau server
    // sudah punya berkas baru — kartu metode pembayaran jadi statis karena
    // JS-nya masih versi sebelum accordion ini ada.
    $assetVer = static fn (string $path) => is_file($p = public_path($path)) ? '?v=' . filemtime($p) : '';
@endphp

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/flash-sale.css') }}?v={{ @filemtime(public_path('assets/css/flash-sale.css')) }}">
    <meta property="og:title" content="{{ $category->label }} — {{ $detail['kindLabel'] }} Termurah | ALIGO">
    <meta property="og:url" content="{{ route('storefront.product', $category->slug) }}">
    <meta property="og:image" content="{{ $detail['image'] }}">
    <meta property="og:type" content="product">
    <link rel="stylesheet" href="{{ asset('assets/css/payment.css') }}{{ $assetVer('assets/css/payment.css') }}">
@endpush

@section('content')
    <main class="ag-main">

        <section class="product-hero">
            <div class="product-hero__banner">
                {{-- Belum ada foto hero global (dilepas — lihat riwayat commit
                     untuk versi dengan public/assets/images/hero/desktop-hero.webp
                     + mobile-hero.webp). Selama itu belum ada, banner pakai
                     fallback solid polos (lihat .product-hero__banner-fallback
                     di aligo-ui.css) — tanpa logo kategori besar di tengah,
                     logo kategori sudah tampil di .product-hero__avatar di
                     bawahnya. Layout/ukuran section (rasio 21:5 desktop, fixed
                     224px mobile/tablet, breakpoint 1024px, overlap avatar)
                     TIDAK berubah — murni di CSS .product-hero__banner,
                     tidak tersentuh oleh ada/tidaknya foto. --}}
                <div class="product-hero__banner-fallback" aria-hidden="true"></div>
                {{-- Satu banner global untuk semua produk & semua device
                     (1983x793, ±2.5:1). object-fit: cover + object-position:
                     center (default) di .product-hero__banner-img — crop
                     natural mengikuti kotak banner, tanpa letterbox. --}}
                <img class="product-hero__banner-img"
                     src="{{ asset('assets/images/product-hero.webp') }}{{ $assetVer('assets/images/product-hero.webp') }}"
                     width="1983" height="793"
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
