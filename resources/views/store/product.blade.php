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

            {{-- Modal input kartu kredit — statis di sini (bukan ikut dirender
                 ulang oleh renderPaymentStep() di purchase-panel.js) supaya
                 listener-nya cukup dipasang sekali. Nomor kartu tidak pernah
                 dikirim ke server ALIGO, hanya ditokenisasi ke Midtrans dari
                 browser — lihat getCreditCardToken() di purchase-panel.js. --}}
            {{-- Modal iframe verifikasi 3DS kartu kredit — WAJIB berbentuk
                 iframe (bukan pindah halaman penuh), karena
                 MidtransNew3ds.authenticate() mengirim hasil verifikasi
                 balik lewat postMessage ke jendela yang memanggilnya. Kalau
                 halaman ini di-redirect penuh, jendela pemanggilnya hilang
                 dan hasil verifikasi gagal disampaikan (pesan generik
                 "system is recovering" dari Midtrans). --}}
            <div class="pp-3ds-modal" data-role="pp-3ds-modal" hidden>
                <div class="pp-3ds-modal__backdrop"></div>
                <div class="pp-3ds-modal__box">
                    <div class="pp-3ds-modal__head">
                        <span>Verifikasi Kartu (3DS)</span>
                    </div>
                    <iframe data-role="pp-3ds-frame" class="pp-3ds-modal__frame" title="Verifikasi 3DS"></iframe>
                </div>
            </div>

            <div class="pp-cc-modal" data-role="pp-cc-modal" hidden>
                <div class="pp-cc-modal__backdrop" data-role="pp-cc-modal-close"></div>
                <div class="pp-cc-modal__box">
                    <div class="pp-cc-modal__head">
                        <div class="pp-cc-modal__head-text">
                            <h3>Detail Kartu</h3>
                            <p>Visa, Mastercard, atau JCB</p>
                        </div>
                        <button type="button" class="pp-cc-modal__x" data-role="pp-cc-modal-close" aria-label="Tutup">&times;</button>
                    </div>
                    <div class="pp-cc-modal__body">
                        <label class="pp-cc-field__label" for="ppCcNumber">Nomor Kartu</label>
                        <input id="ppCcNumber" type="text" inputmode="numeric" autocomplete="cc-number"
                               maxlength="23" placeholder="0000 0000 0000 0000" class="pp-cc-input pp-cc-input--number"
                               data-role="cc-number-modal">

                        <div class="pp-cc-modal__row">
                            <div>
                                <label class="pp-cc-field__label" for="ppCcExpMonth">Bulan</label>
                                <input id="ppCcExpMonth" type="text" inputmode="numeric" autocomplete="cc-exp-month"
                                       maxlength="2" placeholder="MM" class="pp-cc-input" data-role="cc-exp-month-modal">
                            </div>
                            <div>
                                <label class="pp-cc-field__label" for="ppCcExpYear">Tahun</label>
                                <input id="ppCcExpYear" type="text" inputmode="numeric" autocomplete="cc-exp-year"
                                       maxlength="4" placeholder="YYYY" class="pp-cc-input" data-role="cc-exp-year-modal">
                            </div>
                            <div>
                                <label class="pp-cc-field__label" for="ppCcCvv">CVV</label>
                                <input id="ppCcCvv" type="password" inputmode="numeric" autocomplete="cc-csc"
                                       maxlength="4" placeholder="123" class="pp-cc-input" data-role="cc-cvv-modal">
                            </div>
                        </div>

                        <p class="pp-cc-modal__error" data-role="pp-cc-modal-error" hidden></p>

                        <p class="pp-hint pp-cc-modal__hint">
                            <x-ag-icon name="lock" />
                            Nomor kartu diproses langsung oleh Midtrans lewat koneksi terenkripsi — tidak pernah
                            tersimpan atau lewat server ALIGO. Pembayaran memerlukan verifikasi 3DS (OTP/App bank)
                            setelah ini.
                        </p>
                    </div>
                    <div class="pp-cc-modal__foot">
                        <button type="button" class="ag-btn ag-btn--ghost" data-role="pp-cc-modal-close">Batal</button>
                        <button type="button" class="ag-btn ag-btn--primary" data-role="pp-cc-modal-save">Simpan Kartu</button>
                    </div>
                </div>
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
    {{-- Wajib untuk kartu kredit: tokenisasi nomor kartu di browser +
         verifikasi 3DS (lihat getCreditCardToken() di purchase-panel.js).
         Nomor kartu TIDAK PERNAH dikirim ke server ALIGO, hanya ke Midtrans
         lewat script ini. Aman dimuat untuk semua pengunjung meski mereka
         tidak memakai kartu kredit — hanya menambah satu request JS kecil. --}}
    <script id="midtrans-script"
            src="https://api.midtrans.com/v2/assets/js/midtrans-new-3ds.min.js"
            data-environment="{{ config('midtrans.is_production') ? 'production' : 'sandbox' }}"
            data-client-key="{{ config('midtrans.client_key') }}"></script>
    <script src="{{ asset('assets/js/purchase-panel.js') }}"></script>
@endpush
