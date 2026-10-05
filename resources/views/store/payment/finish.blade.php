@extends('store.layouts.app', ['page' => 'payment'])

@section('title', 'Pembayaran Selesai — ALIGO')
@section('robots', 'noindex,nofollow')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/payment.css') }}">
@endpush

@section('content')
    <main class="ag-main">
        <section class="ag-section ag-section--tight">
            <div class="ag-shell" style="max-width:560px">
                <div class="ag-card ag-pay-center">
                    <x-ag-icon name="shield" class="ag-pay-status-icon" style="color:var(--ag-lime)" />
                    <h1 style="margin:0 0 8px;font-family:var(--ag-font-display);font-size:20px">Terima kasih!</h1>
                    <p>
                        Proses pembayaran Anda sudah kami terima. Status akhir mengikuti konfirmasi dari penyedia
                        pembayaran — Anda bisa memeriksanya kapan saja lewat halaman Cek/Konfirmasi Pembayaran memakai nomor
                        invoice yang dikirim ke email.
                    </p>
                    <a href="{{ auth('customer')->check() ? route('storefront.dashboard.history') : route('storefront.invoices') }}"
                       class="ag-btn ag-btn--primary ag-btn--block" style="margin-top:14px">
                        Cek Status Transaksi
                    </a>
                    <a href="{{ route('storefront.home') }}" class="ag-btn ag-btn--ghost ag-btn--block" style="margin-top:10px">
                        Kembali ke Beranda
                    </a>
                </div>
            </div>
        </section>
    </main>
@endsection
