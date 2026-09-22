@extends('store.layouts.app', ['page' => 'akun'])

@section('title', 'Cek Email Kamu — ALIGO')
@section('description', 'Tautan reset kata sandi sudah dikirim bila email kamu terdaftar.')

@push('head')
    <meta name="robots" content="noindex,nofollow">
@endpush

@section('content')
    <main class="ag-auth">
        <div class="ag-auth__card ag-auth__card--center">
            <div class="ag-auth__icon">
                <x-ag-icon name="mail" />
            </div>

            <h1 class="ag-auth__title">Cek Email Kamu</h1>
            <p class="ag-auth__subtitle">{{ $message }}</p>

            <a href="{{ route('storefront.login') }}" class="ag-btn ag-btn--primary ag-btn--block ag-btn--lg ag-auth__cta">Kembali ke halaman Masuk</a>
        </div>
    </main>
@endsection
