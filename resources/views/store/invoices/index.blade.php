@extends('store.layouts.app', ['page' => 'invoices'])

@section('title', 'Cek Transaksi — ALIGO')
@section('robots', 'noindex,nofollow')
@section('description', 'Lacak status pesanan Anda di ALIGO menggunakan nomor invoice.')

@push('head')
    @include('store.partials.invoice-result-styles')
@endpush

@section('content')
    <main class="ag-main">
        <section class="ag-invoice-hero">
            <div class="ag-shell ag-invoice-hero__inner">
                <h1>Cek Transaksi Anda dengan Mudah dan Cepat</h1>
                <p>Lihat status pesanan Anda menggunakan nomor invoice.</p>

                <form method="GET" action="{{ route('storefront.invoices.search') }}" class="ag-invoice-form" data-loading-title="Mencari invoice...">
                    <label for="invoiceRef" class="ag-invoice-form__label">Cari status pesanan Anda di sini</label>
                    <div class="ag-invoice-form__row">
                        <input id="invoiceRef" type="text" name="reference" class="ag-input" required
                               value="{{ old('reference', $searched ?? '') }}"
                               placeholder="Masukkan nomor invoice (contoh: ALG260904091702BDCS)" autocomplete="off">
                        <button type="submit" class="ag-btn ag-btn--primary">
                            <x-ag-icon name="search" /> Cari Invoice
                        </button>
                    </div>
                    <p class="ag-invoice-form__hint">
                        Nomor invoice dikirim lewat email tagihan atau tertera di halaman pembayaran.
                    </p>

                    @if ($errors->any())
                        <p class="ag-form-error" role="alert">
                            <x-ag-icon name="info" />
                            {{ $errors->first() }}
                        </p>
                    @endif
                </form>
            </div>
        </section>

        @isset($searched)
            <section class="ag-section ag-section--tight">
                <div class="ag-shell">
                    @if (!empty($notFound))
                        <div class="ag-card ag-invoice-result">
                            <x-ag-icon name="info" />
                            <div>
                                <p class="ag-invoice-result__title">Invoice tidak ditemukan</p>
                                <p class="ag-invoice-result__meta">
                                    Tidak ada transaksi dengan nomor "{{ $searched }}". Periksa kembali nomor invoice-mu.
                                </p>
                            </div>
                        </div>
                    @elseif (isset($transaction))
                        <div class="ag-card ag-invoice-result ag-invoice-result--detail">
                            <div class="ag-invoice-result__head">
                                <div>
                                    <p class="ag-invoice-result__label">Nomor Invoice</p>
                                    <p class="ag-mono ag-invoice-result__ref">{{ $transaction->reference }}</p>
                                </div>
                                <span class="ag-badge ag-badge--{{ $orderStatus['tone'] }}">{{ $orderStatus['label'] }}</span>
                            </div>

                            <div class="ag-invoice-result__grid">
                                <div>
                                    <p class="ag-invoice-result__label">Layanan</p>
                                    <p><x-service-name :value="$transaction->service_name" /></p>
                                </div>
                                <div>
                                    <p class="ag-invoice-result__label">Tujuan</p>
                                    <p>
                                        {{ $transaction->target }}@if ($transaction->display_zone)
                                            <span class="ag-muted"> ({{ $transaction->display_zone }})</span>
                                        @endif
                                    </p>
                                </div>
                                @if ($maskedPhone)
                                    <div>
                                        <p class="ag-invoice-result__label">No. WhatsApp</p>
                                        <p class="ag-mono">{{ $maskedPhone }}</p>
                                    </div>
                                @endif
                                <div>
                                    <p class="ag-invoice-result__label">Harga</p>
                                    <p>Rp {{ number_format((int) $transaction->sell_price, 0, ',', '.') }}</p>
                                </div>
                                <div>
                                    <p class="ag-invoice-result__label">Tanggal</p>
                                    <p>{{ $transaction->created_at->format('d/m/Y H:i') }}</p>
                                </div>
                            </div>

                            @if ($transaction->status === \App\Models\VipTransaction::STATUS_UNPAID)
                                <p class="ag-note">
                                    Pesanan ini belum dibayar. Bila Anda masih ingin melanjutkan, silakan buka kembali
                                    halaman produk dan lakukan pemesanan baru.
                                </p>
                            @endif

                            {{-- Hasil pesanan (token/kode/link/akses) hanya tampil di halaman
                                 pesanan dan hanya untuk pemilik; nomor invoice saja tidak cukup. --}}
                            @if ($transaction->is_settled)
                                <a href="{{ route('storefront.payment.show', $transaction->reference) }}"
                                   class="ag-btn ag-btn--ghost ag-btn--block" style="margin-top:14px">
                                    Lihat Hasil Pesanan
                                </a>
                            @endif
                        </div>
                    @endif
                </div>
            </section>
        @endisset
    </main>
@endsection
