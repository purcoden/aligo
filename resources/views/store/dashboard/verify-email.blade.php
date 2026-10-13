@extends('store.dashboard.layout')

@section('title', 'Verifikasi Email Baru — ALIGO')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/otp.css') }}?v={{ @filemtime(public_path('assets/css/otp.css')) ?: 1 }}">
@endpush

@section('dashboard')
    <div class="ag-page__head">
        <h1>Verifikasi email baru</h1>
        <p>Email barumu berlaku setelah kode yang kami kirim ke alamat itu dimasukkan.</p>
    </div>

    <section class="ag-card ag-otp-card">
        @include('store.partials.otp-card', ['changeLabel' => 'Batalkan penggantian email'])
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/otp-form.js') }}?v={{ @filemtime(public_path('assets/js/otp-form.js')) ?: 1 }}" defer></script>
@endpush
