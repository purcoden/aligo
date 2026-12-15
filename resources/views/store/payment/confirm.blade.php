@extends('store.layouts.app', ['page' => 'confirm'])

@section('title', 'Konfirmasi Pembayaran — ALIGO')
@section('description', 'Konfirmasikan pembayaran transfer manual atau QRIS ALIGO dengan nomor referensi pesanan.')

@push('head')
    <meta name="robots" content="noindex">
    @include('store.partials.payment-confirm-styles')
@endpush

@section('content')
    <main class="ag-main">
        <section class="ag-section ag-section--tight">
            <div class="ag-shell">
                <div class="ag-card ag-lookup">

                    <h1 style="font-size:19px;margin:0 0 6px">Konfirmasi Pembayaran</h1>
                    <p class="ag-muted" style="font-size:13.5px;line-height:1.6;margin:0">
                        Sudah transfer ke rekening ALIGO atau membayar lewat QRIS kami? Masukkan nomor
                        referensi pesanan untuk mengirim bukti bayar. Tanpa login — tamu maupun member sama saja.
                    </p>

                    @if (!empty($notFound))
                        <p class="ag-form-error" role="alert" style="margin-top:16px">
                            <x-ag-icon name="info" />
                            Pesanan dengan nomor referensi <strong>{{ $reference }}</strong> tidak ditemukan.
                            Periksa kembali penulisannya — nomor referensi ada di email tagihan yang kami kirim.
                        </p>
                    @endif

                    @error('reference')
                        <p class="ag-form-error" role="alert" style="margin-top:16px">
                            <x-ag-icon name="info" />
                            {{ $message }}
                        </p>
                    @enderror

                    <form method="POST" action="{{ route('storefront.payment-confirmation.search') }}" class="ag-lookup__form" data-loading-title="Mencari pesanan...">
                        @csrf
                        <label class="ag-field">
                            <span class="ag-field__label">Nomor Referensi</span>
                            <input id="reference"
                                   name="reference"
                                   class="ag-input ag-mono"
                                   value="{{ old('reference', $reference) }}"
                                   placeholder="ALG260912XXXXXX"
                                   autocomplete="off"
                                   autocapitalize="characters"
                                   spellcheck="false"
                                   inputmode="text"
                                   maxlength="40"
                                   required>
                        </label>
                        <span class="ag-cfm__note">Contoh: ALG260912084512AB3C</span>

                        <button type="submit" class="ag-btn ag-btn--primary ag-btn--block ag-btn--lg">
                            Lanjut Konfirmasi
                        </button>
                    </form>

                    <ol class="ag-lookup__steps">
                        <li>Bayar sesuai nominal dan tujuan yang tertera di halaman pembayaran.</li>
                        <li>Masukkan nomor referensi di atas.</li>
                        <li>Isi data pengirim dan unggah bukti bayar.</li>
                        <li>Admin memverifikasi pembayaran. Verifikasi dilakukan manual dan lama prosesnya tidak dapat dipastikan; pesanan baru diteruskan ke penyedia layanan setelah disetujui.</li>
                    </ol>
                </div>

                <p class="ag-muted" style="text-align:center;font-size:12.5px;margin-top:16px">
                    Lupa nomor referensi? <a href="{{ route('storefront.invoices') }}">Cek Transaksi</a>
                    atau <a href="{{ config('storefront.whatsapp.link') }}" target="_blank" rel="noopener">hubungi kami via WhatsApp</a>.
                </p>
            </div>
        </section>
    </main>
@endsection
