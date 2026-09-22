@extends('store.layouts.app', ['page' => 'home', 'bodyClass' => 'pp-has-sticky-cta'])

@section('title', $category->label . ' — ' . $detail['kindLabel'] . ' Termurah | ALIGO')
@section('description', 'Beli ' . $category->label . ' di ALIGO. Proses otomatis, harga bersaing, buka 24 jam dengan metode pembayaran terlengkap di Indonesia.')
@section('canonical', route('storefront.product', $category->slug))

@push('head')
    <meta property="og:title" content="{{ $category->label }} — {{ $detail['kindLabel'] }} Termurah | ALIGO">
    <meta property="og:url" content="{{ route('storefront.product', $category->slug) }}">
    <meta property="og:image" content="{{ $detail['image'] }}">
    <meta property="og:type" content="product">
    <link rel="stylesheet" href="{{ asset('assets/css/payment.css') }}">
@endpush

@section('content')
    <main class="ag-main">

        @php
            // Banner hero — GLOBAL untuk SEMUA produk (bukan per-slug/per-game).
            // Cuma 2 file statis, dipakai sama persis di setiap halaman produk.
            // File-based (bukan DB/admin panel/R2 — beda dari image_path/
            // image_thumb kategori yang di-upload admin lewat
            // App\Services\ImageUploadService): tinggal ganti isi file untuk
            // update tampilan semua produk sekaligus, tidak perlu migrasi
            // kolom atau ubah controller/model.
            //
            // Path tetap:
            //   public/assets/images/hero/desktop-hero.webp (1600x380, rasio 21:5)
            //   public/assets/images/hero/mobile-hero.webp  (780x430, ~1.81:1)
            // Breakpoint <source> di bawah (1024px) HARUS sama dengan
            // breakpoint aspect-ratio di aligo-ui.css — kalau salah satu
            // diubah, ubah juga yang satunya.
            // Kalau salah satu/kedua file belum ada, is_file() gagal dan
            // section di bawah otomatis pakai fallback gradient + logo
            // kategori (bukan menstretch foto kotak kecil yang sekarang jadi
            // banner lebar — hasilnya pecah/blur).
            $heroBannerDesktopPath = 'assets/images/hero/desktop-hero.webp';
            $heroBannerMobilePath  = 'assets/images/hero/mobile-hero.webp';

            $heroBannerDesktop = is_file(public_path($heroBannerDesktopPath)) ? asset($heroBannerDesktopPath) : null;
            $heroBannerMobile  = is_file(public_path($heroBannerMobilePath)) ? asset($heroBannerMobilePath) : null;
        @endphp

        <section class="product-hero">
            <div class="product-hero__banner">
                @if($heroBannerDesktop || $heroBannerMobile)
                    <picture>
                        @if($heroBannerDesktop)
                            <source media="(min-width: 1024px)" srcset="{{ $heroBannerDesktop }}">
                        @endif
                        <img src="{{ $heroBannerMobile ?? $heroBannerDesktop }}" alt="{{ $category->label }}" class="product-hero__banner-img" fetchpriority="high">
                    </picture>
                @else
                    <div class="product-hero__banner-fallback" aria-hidden="true">
                        <img src="{{ $detail['image'] }}" alt="" class="product-hero__banner-fallback-logo">
                    </div>
                @endif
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

            {{-- Modal pilih sub-metode (bank VA, gerai retail, e-wallet,
                 rekening transfer manual) — daftar opsi diisi JS lewat
                 renderMethodModalList() di purchase-panel.js, karena
                 jumlah & isinya beda per grup dan bisa berubah dari admin
                 (rekening transfer manual, biaya, dst). --}}
            <div class="pp-method-modal" data-role="pp-method-modal" hidden>
                <div class="pp-method-modal__backdrop" data-role="pp-method-modal-close"></div>
                <div class="pp-method-modal__box">
                    <div class="pp-method-modal__head">
                        <h3 data-role="pp-method-modal-title">Pilih Metode</h3>
                        <button type="button" class="pp-cc-modal__x" data-role="pp-method-modal-close" aria-label="Tutup">&times;</button>
                    </div>
                    <div class="pp-method-modal__list" data-role="pp-method-modal-list"></div>
                </div>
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
    <script src="{{ asset('assets/js/purchase-panel.js') }}"></script>
@endpush
