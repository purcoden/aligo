{{--
    Isi halaman detail produk (hero + data produk + panel beli). SATU markup untuk
    halaman publik /produk/{slug} DAN halaman order di dashboard — bukan salinan,
    jadi hero, banner, info, nominal, form akun, dan seluruh komponennya selalu
    identik. Yang berbeda hanya pembungkus layout (layouts/app vs layouts/dashboard).

    Variabel: $category (ServiceCategory), $detail (payload purchasePayload()).
--}}
@php
    $assetVer = static fn (string $path) => is_file($p = public_path($path)) ? '?v=' . filemtime($p) : '';
@endphp

    <section class="product-hero" aria-labelledby="main-title">
        {{-- 1. Top Banner Full-Width (340px desktop, 224px tablet/mobile) --}}
        <div class="product-hero__banner">
            <img class="product-hero__banner-img"
                 src="{{ \App\Support\Media::publicUrl('assets/images/product-hero-rebuild-v2.webp') . $assetVer('assets/images/product-hero-rebuild-v2.webp') }}"
                 width="2880" height="512"
                 alt="Banner Top Up ALIGO"
                 fetchpriority="high" decoding="async">
        </div>

        {{-- 2. Order-Header Graphic Bar (watermark ALIGO TOP UP + sudut grafis + overlapping 3D product card) --}}
        <div class="product-hero__header"
             style="background-image: url('{{ \App\Support\Media::publicUrl('assets/images/order-header-bg-aligo.webp') . $assetVer('assets/images/order-header-bg-aligo.webp') }}');">
            <div class="ag-shell product-hero__inner">
                <div class="product-hero__row">
                    <div class="product-hero__avatar-outer">
                        <div class="product-hero__avatar-wrap">
                            <div class="product-hero__avatar">
                                @include('store.partials.country-flag-badge', ['category' => $category])
                                <img src="{{ $detail['image'] }}" alt="{{ $category->country_badge ? $category->display_label : ($seoName ?? $category->label) }}" fetchpriority="high" decoding="async">
                            </div>
                        </div>
                    </div>

                    <div class="product-hero__meta">
                        <h1 id="main-title" class="product-hero__title">{{ $category->country_badge ? $category->display_label : ($seoName ?? $category->label) }}</h1>
                        <p class="product-hero__publisher">{{ $category->subtitle }}</p>

                        <div class="product-hero__badges product-hero__badges--desktop">
                            <span class="product-hero__badge product-hero__badge--bolt"><x-ag-icon name="bolt" />Proses Cepat</span>
                            <span class="product-hero__badge product-hero__badge--chat"><x-ag-icon name="headset" />Layanan Chat 24/7</span>
                            <span class="product-hero__badge product-hero__badge--shield"><x-ag-icon name="shield" />Pembayaran Aman!</span>
                        </div>
                    </div>
                </div>

                <div class="product-hero__badges product-hero__badges--mobile">
                    <span class="product-hero__badge product-hero__badge--bolt"><x-ag-icon name="bolt" />Proses Cepat</span>
                    <span class="product-hero__badge product-hero__badge--chat"><x-ag-icon name="headset" />Layanan Chat 24/7</span>
                    <span class="product-hero__badge product-hero__badge--shield"><x-ag-icon name="shield" />Pembayaran Aman!</span>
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
                    <button type="button" class="pp-order-btn is-disabled" data-role="pp-order-button" disabled aria-disabled="true" data-checkout-ready="false">
                        <x-ag-icon name="coins" />
                        <span class="pp-order-btn__label" data-role="pp-order-button-label">Pilih Nominal Top Up</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
