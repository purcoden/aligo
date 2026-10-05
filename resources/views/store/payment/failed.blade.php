@extends('store.layouts.app', ['page' => 'payment'])

@section('title', 'Pembayaran Gagal — ALIGO')
@section('robots', 'noindex,nofollow')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/payment.css') }}">
@endpush

@section('content')
    <main class="ag-main">
        <section class="ag-section ag-section--tight">
            <div class="ag-shell" style="max-width:560px">
                <div class="ag-card ag-pay-center">
                    <x-ag-icon name="info" class="ag-pay-status-icon" style="color:var(--ag-pink)" />
                    <h1 style="margin:0 0 8px;font-family:var(--ag-font-display);font-size:20px">Pembayaran Belum Berhasil</h1>
                    <p>
                        Transaksi tidak selesai atau dibatalkan. Anda bisa memeriksa status pesanan Anda lewat halaman
                        Cek/Konfirmasi Pembayaran, atau kembali ke katalog untuk memesan ulang.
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
