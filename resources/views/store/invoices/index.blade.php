@extends('store.layouts.app', ['page' => 'invoices', 'bodyClass' => 'tgz-page tgz-invoices'])

@section('title', 'Cek Transaksi — ALIGO')
@section('robots', 'noindex,nofollow')
@section('description', 'Lacak status pesanan Anda di ALIGO menggunakan nomor invoice.')

@php
    $assetVer = static fn (string $path) => is_file($p = public_path($path)) ? '?v=' . filemtime($p) : '';
    $waLink = config('storefront.whatsapp.link');
@endphp

@push('head')
    @include('store.partials.invoice-result-styles')
    <link rel="stylesheet" href="{{ asset('css/topupgamez-invoices.css') }}{{ $assetVer('css/topupgamez-invoices.css') }}">
@endpush

@section('content')
    <main class="ag-main tgz-trx-main">
        <div class="tgz-shell">
            <div class="tgz-trx-layout">
                {{-- ======================= LEFT COLUMN (70%) ======================= --}}
                <div class="tgz-trx-left">
                    {{-- Hero Banner Card (ALIGO Invoices) --}}
                    <section class="tgz-trx-hero">
                        <h1>Cek Transaksi</h1>
                        <p>
                            Transaksimu akan otomatis diproses, umumnya akan selesai dalam 1-2 detik namun jika kamu
                            mengalami masalah silahkan cari transaksimu disini.
                        </p>
                    </section>

                    {{-- Search Form + Result + Recent 10 Transactions Card --}}
                    <section class="tgz-trx-card">
                        <form method="GET" action="{{ route('storefront.invoices.search') }}" id="tgz-trx-form" data-loading-title="Mencari invoice...">
                            <label for="invoiceRef" class="tgz-trx-label">Lacak Pesanan Anda</label>
                            <div class="tgz-trx-pill">
                                <input id="invoiceRef"
                                       type="text"
                                       name="reference"
                                       required
                                       value="{{ old('reference', $searched ?? '') }}"
                                       placeholder="Nomor Faktur / Kode Pesanan"
                                       autocomplete="off">
                                <button type="submit" class="tgz-trx-pill__btn" id="tgz-trx-submit" aria-label="Cari transaksi">
                                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <circle cx="11" cy="11" r="8"></circle>
                                        <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                                    </svg>
                                </button>
                            </div>
                            <div class="tgz-trx-pill" style="margin-top: 10px;">
                                <input id="invoiceEmail"
                                       type="email"
                                       name="email"
                                       value="{{ old('email', $searchedEmail ?? '') }}"
                                       placeholder="Email pemesan (opsional untuk verifikasi)"
                                       autocomplete="email">
                            </div>
                            <p class="tgz-trx-hint">
                                Masukkan nomor faktur/invoice yang tertera di halaman pembayaran atau email tagihan.
                            </p>

                            @if ($errors->any())
                                <p class="tgz-trx-error" role="alert">
                                    <x-ag-icon name="info" />
                                    <span>{{ $errors->first() }}</span>
                                </p>
                            @endif
                        </form>

                        {{-- Search Result States (100% ALIGO Backend InvoiceController) --}}
                        @isset($searched)
                            @if (!empty($notFound))
                                <div class="tgz-trx-empty" role="status">
                                    <div class="tgz-trx-empty__art">
                                        <img src="{{ \App\Support\Media::publicUrl('assets/aligo/ui/produk_empty.gif') }}" alt="Invoice Tidak Ditemukan" loading="eager">
                                    </div>
                                    <h2>Invoice Tidak Ditemukan</h2>
                                    <p>
                                        Tidak ada transaksi dengan nomor faktur <strong>"{{ $searched }}"</strong>. Periksa kembali nomor invoice Anda lalu coba lagi.
                                    </p>
                                    <a href="{{ route('storefront.invoices') }}" class="tgz-trx-empty__btn">Muat Ulang</a>
                                </div>
                            @elseif (isset($transaction))
                                <div class="tgz-trx-detail ag-invoice-result ag-invoice-result--detail">
                                    <div class="ag-invoice-result__head">
                                        <div>
                                            <p class="ag-invoice-result__label">Nomor Faktur</p>
                                            <p class="ag-mono ag-invoice-result__ref">{{ $transaction->reference }}</p>
                                        </div>
                                        <span class="ag-badge ag-badge--{{ $orderStatus['tone'] }}">{{ $orderStatus['label'] }}</span>
                                    </div>

                                    <div class="ag-invoice-result__grid">
                                        <div>
                                            <p class="ag-invoice-result__label">Produk / Layanan</p>
                                            <p><x-service-name :value="$transaction->service_name" /></p>
                                        </div>
                                        <div>
                                            <p class="ag-invoice-result__label">Tujuan</p>
                                            <p>
                                                {{ $displayTarget ?? $transaction->target }}@if (!empty($isVerifiedOwner) && $transaction->display_zone)
                                                    <span class="ag-muted"> ({{ $transaction->display_zone }})</span>
                                                @endif
                                            </p>
                                        </div>
                                        <div>
                                            <p class="ag-invoice-result__label">Metode Pembayaran</p>
                                            <p>{{ $paymentMethodLabel ?? '-' }}</p>
                                        </div>
                                        @if ($maskedPhone)
                                            <div>
                                                <p class="ag-invoice-result__label">No. WhatsApp</p>
                                                <p class="ag-mono">{{ $maskedPhone }}</p>
                                            </div>
                                        @endif
                                        <div>
                                            <p class="ag-invoice-result__label">Total Pembayaran</p>
                                            @php
                                                $invFx = is_array(data_get($transaction->meta, 'currency_snapshot')) ? data_get($transaction->meta, 'currency_snapshot') : null;
                                                $invDisplayTotal = $invFx['display_total_label']
                                                    ?? ('Rp ' . number_format((int) ($displayAmount ?? $transaction->payment_amount ?: $transaction->sell_price), 0, ',', '.'));
                                            @endphp
                                            <p data-role="invoice-total-display">{{ $invDisplayTotal }}</p>
                                        </div>
                                        <div>
                                            <p class="ag-invoice-result__label">Tanggal &amp; Waktu</p>
                                            <p>{{ $transaction->created_at->format('Y-m-d H:i:s') }}</p>
                                        </div>
                                    </div>

                                    @if ($transaction->status === \App\Models\VipTransaction::STATUS_UNPAID)
                                        <p class="ag-note">
                                            Pesanan ini belum dibayar. Bila Anda masih ingin melanjutkan, silakan buka kembali
                                            halaman produk dan lakukan pemesanan baru.
                                        </p>
                                    @endif

                                    @if ($transaction->is_settled)
                                        <a href="{{ route('storefront.payment.show', $transaction->reference) }}"
                                           class="tgz-trx-detail__cta">
                                            Lihat Hasil Pesanan
                                        </a>
                                    @endif
                                </div>
                            @endif
                        @endisset

                        {{-- Riwayat Transaksi Pribadi (HANYA untuk pelanggan yang login; tidak pernah menampilkan transaksi pengguna lain) --}}
                        @if (isset($customerTransactions))
                            <div class="tgz-trx-table-wrap">
                                <table class="tgz-trx-table">
                                    <thead>
                                        <tr>
                                            <th>Faktur</th>
                                            <th>Layanan</th>
                                            <th>Nominal</th>
                                            <th>Tanggal &amp; Waktu</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    @if ($customerTransactions->isNotEmpty())
                                        <tbody>
                                            @foreach ($customerTransactions as $trx)
                                                @php
                                                    $rowStatus = \App\Support\CustomerOrderStatus::resolve($trx);
                                                    $pillClass = match ($rowStatus['tone']) {
                                                        \App\Support\CustomerOrderStatus::TONE_SUCCESS => 'tgz-status-pill--success',
                                                        \App\Support\CustomerOrderStatus::TONE_DANGER => 'tgz-status-pill--failed',
                                                        default => 'tgz-status-pill--pending',
                                                    };
                                                    $pillLabel = $rowStatus['label'];
                                                @endphp
                                                <tr>
                                                    <td class="ag-mono">
                                                        <a href="{{ route('storefront.invoices.search', ['reference' => $trx->reference]) }}">{{ $trx->reference }}</a>
                                                    </td>
                                                    <td>{{ $trx->service_name }}</td>
                                                    @php
                                                        $rowFx = is_array(data_get($trx->meta, 'currency_snapshot')) ? data_get($trx->meta, 'currency_snapshot') : null;
                                                        $rowTotal = $rowFx['display_total_label']
                                                            ?? ('Rp ' . number_format((int) ($trx->payment_amount ?: $trx->sell_price), 0, ',', '.'));
                                                    @endphp
                                                    <td>{{ $rowTotal }}</td>
                                                    <td>{{ $trx->created_at?->format('Y-m-d H:i:s') }}</td>
                                                    <td><span class="tgz-status-pill {{ $pillClass }}">{{ $pillLabel }}</span></td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    @endif
                                </table>

                                @if ($customerTransactions->isEmpty())
                                    <div class="tgz-trx-table-empty">
                                        Belum ada riwayat transaksi pada akun Anda.
                                    </div>
                                @elseif ($customerTransactions->hasPages())
                                    <div style="margin-top: 12px;">
                                        {{ $customerTransactions->links() }}
                                    </div>
                                @endif
                            </div>
                        @else
                            <div class="tgz-trx-table-empty">
                                Demi privasi pelanggan, riwayat transaksi tidak ditampilkan ke publik. Masukkan nomor faktur Anda di atas atau <a href="{{ route('storefront.login') }}">masuk ke akun</a> untuk melihat riwayat pesanan Anda.
                            </div>
                        @endif
                    </section>
                </div>

                {{-- ======================= RIGHT STICKY SIDEBAR (30%) ======================= --}}
                <aside class="tgz-trx-right">
                    {{-- Card 1: ALIGO Quick Top Up CTA --}}
                    <div class="tgz-reseller-card">
                        <div class="tgz-reseller-card__content">
                            <h1>Top Up Instan 24 Jam, Cepat &amp; Aman!</h1>
                            <h2>Pilih game dan produk digital favoritmu dengan proses otomatis dan pembayaran lengkap.</h2>
                            <a href="{{ route('storefront.home') }}#katalog" class="tgz-reseller-card__btn">Top Up Sekarang</a>
                        </div>
                    </div>

                    {{-- Card 2: Help Center ("Ada Kendala?") --}}
                    <div class="tgz-help-card">
                        <div class="tgz-help-card__body">
                            <h3>Ada Kendala?</h3>
                            <p>Jika ada kendala pemesanan silahkan hubungi kami!</p>
                            <a href="{{ route('storefront.contact') }}" class="tgz-help-card__btn">Pusat Bantuan</a>
                        </div>
                        <div class="tgz-help-card__art">
                            <img src="{{ \App\Support\Media::publicUrl('assets/aligo/ui/help_center.webp') }}" alt="Pusat Bantuan" width="215" height="131" loading="lazy" decoding="async">
                        </div>
                    </div>

                    {{-- Card 3: Social Media & Support Banner --}}
                    <div class="tgz-social-card">
                        <div class="tgz-social-card__banner">
                            <img src="{{ \App\Support\Media::publicUrl('assets/aligo/ui/socialmedia.webp') }}" alt="Ikuti sosial media ALIGO" width="960" height="640" loading="lazy" decoding="async">
                        </div>
                        <div class="tgz-social-card__body">
                            <h3>Ikuti sosial media kami!</h3>
                            <div class="tgz-social-card__links">
                                @if (filled($waLink))
                                    <a href="{{ $waLink }}" target="_blank" rel="noopener noreferrer" class="tgz-social-card__icon" aria-label="WhatsApp ALIGO">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="currentColor" viewBox="0 0 256 256" aria-hidden="true"><path d="M187.58,144.84l-32-16a8,8,0,0,0-8,.5l-14.69,9.8a40.55,40.55,0,0,1-16-16l9.8-14.69a8,8,0,0,0,.5-8l-16-32A8,8,0,0,0,104,64a40,40,0,0,0-40,40,88.1,88.1,0,0,0,88,88,40,40,0,0,0,40-40A8,8,0,0,0,187.58,144.84ZM152,176a72.08,72.08,0,0,1-72-72A24,24,0,0,1,99.29,80.46l11.48,23L101,118a8,8,0,0,0-.73,7.51,56.47,56.47,0,0,0,30.15,30.15A8,8,0,0,0,138,155l14.61-9.74,23,11.48A24,24,0,0,1,152,176ZM128,24A104,104,0,0,0,36.18,176.88L24.83,210.93a16,16,0,0,0,20.24,20.24l34.05-11.35A104,104,0,1,0,128,24Zm0,192a87.87,87.87,0,0,1-44.06-11.81,8,8,0,0,0-6.54-.67L40,216,52.47,178.6a8,8,0,0,0-.66-6.54A88,88,0,1,1,128,216Z"></path></svg>
                                    </a>
                                @endif
                                <a href="{{ route('storefront.contact') }}" class="tgz-social-card__icon" aria-label="Bantuan & Kontak ALIGO">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="currentColor" viewBox="0 0 256 256" aria-hidden="true"><path d="M224,48H32a8,8,0,0,0-8,8V192a16,16,0,0,0,16,16H216a16,16,0,0,0,16-16V56A8,8,0,0,0,224,48Zm-96,85.15L52.57,64H203.43ZM98.71,128,40,181.81V74.19Zm11.84,10.85,12,11.05a8,8,0,0,0,10.82,0l12-11.05,58,53.15H52.57ZM157.29,128,216,74.18V181.82Z"></path></svg>
                                </a>
                            </div>
                        </div>
                    </div>
                </aside>
            </div>
        </div>
    </main>
@endsection

@push('scripts')
    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
        (function () {
            var form = document.getElementById('tgz-trx-form');
            var input = document.getElementById('invoiceRef');
            var btn = document.getElementById('tgz-trx-submit');
            if (!input || !btn) return;
            function sync() {
                btn.disabled = input.value.trim().length === 0;
            }
            input.addEventListener('input', sync);
            sync();
            if (form) {
                form.addEventListener('submit', function () {
                    if (input.value.trim().length > 0) {
                        btn.classList.add('is-loading');
                    }
                });
            }
        })();
    </script>
@endpush
