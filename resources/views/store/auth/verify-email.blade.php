@extends('store.layouts.bare', ['bodyClass' => 'ag-auth-page'])

@section('title', 'Verifikasi Email — ALIGO')
@section('description', 'Masukkan kode verifikasi yang dikirim ke emailmu.')

@push('head')
    <meta name="robots" content="noindex,nofollow">
    @include('store.partials.auth-brand-styles')
    <link rel="stylesheet" href="{{ asset('assets/css/otp.css') }}?v={{ @filemtime(public_path('assets/css/otp.css')) ?: 1 }}">
@endpush

@section('content')
    <main class="ag-auth">
        <div class="ag-auth__card">
            <h1 class="ag-auth__title">Verifikasi email</h1>
            <p class="ag-auth__subtitle">Satu langkah lagi sebelum akunmu bisa dipakai.</p>

            @include('store.partials.otp-card', ['changeLabel' => 'Salah email? Daftar ulang dengan email lain'])
        </div>
    </main>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/otp-form.js') }}?v={{ @filemtime(public_path('assets/js/otp-form.js')) ?: 1 }}" defer></script>
@endpush
