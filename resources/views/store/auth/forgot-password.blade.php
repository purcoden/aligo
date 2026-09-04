@extends('store.layouts.app', ['page' => 'akun'])

@section('title', 'Lupa Kata Sandi — ALIGO')
@section('description', 'Atur ulang kata sandi akun ALIGO kamu.')

@push('head')
    <meta name="robots" content="noindex,nofollow">
@endpush

@section('content')
    <main class="ag-auth">
        @if (session('status'))
            <div class="ag-toast page-toast">
                <x-ag-icon name="info" />
                <span>{{ session('status') }}</span>
            </div>
        @endif

        <a href="{{ route('storefront.home') }}" class="ag-auth__logo">
            <img src="{{ asset('assets/images/general/logo.webp') }}" alt="{{ config('storefront.brand') }}" width="180" height="120">
        </a>

        <div class="ag-auth__card">
            <h1 class="ag-auth__title">Lupa Kata Sandi</h1>
            <p class="ag-auth__subtitle">
                Masukkan email yang kamu pakai daftar. Kami kirim tautan untuk mengatur ulang kata sandimu.
            </p>

            {{-- Tidak ada pengecekan "email tidak ditemukan" di sisi klien atau
                 server yang ditampilkan berbeda dari kasus berhasil — lihat
                 catatan di PasswordResetController::sendResetLink(). --}}
            <form method="POST" action="{{ route('storefront.password.email') }}" class="ag-auth__form">
                @csrf

                <label class="ag-field">
                    <span class="ag-field__label">Alamat email</span>
                    <input id="email" name="email" type="email" class="ag-input" required autofocus
                           value="{{ old('email') }}" placeholder="nama@email.com">
                </label>

                @if ($errors->any())
                    <p class="ag-form-error" role="alert">
                        <x-ag-icon name="info" />
                        {{ $errors->first() }}
                    </p>
                @endif

                <button type="submit" class="ag-btn ag-btn--primary ag-btn--block ag-btn--lg">Kirim Tautan Reset</button>
            </form>

            <p class="ag-auth__footer">
                Sudah ingat kata sandimu?
                <a href="{{ route('storefront.login') }}">Masuk di sini</a>
            </p>
        </div>
    </main>
@endsection
