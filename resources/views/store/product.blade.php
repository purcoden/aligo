@extends('store.layouts.app', ['page' => 'home'])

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

        <section class="product-hero">
            <div class="ag-shell product-hero__inner">
                <div class="product-hero__avatar">
                    <img src="{{ $detail['image'] }}" alt="{{ $category->label }}" fetchpriority="high">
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
                         DI SINI, sebelum checkout — bukan di dalam popup Snap
                         seperti versi sebelumnya (lihat catatan panjang di
                         kepala purchase-panel.js). --}}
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

                    <button type="button" class="pp-order-btn" data-role="pp-order-button">
                        <x-ag-icon name="coins" />
                        Pesan sekarang
                    </button>
                </div>
            </div>
        </div>
    </main>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/purchase-panel.js') }}"></script>
@endpush
