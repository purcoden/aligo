@extends('store.layouts.bare')

@section('title', 'Lupa Kata Sandi — ALIGO')
@section('description', 'Atur ulang kata sandi akun ALIGO kamu.')

@section('robots', 'noindex,nofollow')

@section('content')
    <main class="ag-auth">
        <div class="ag-auth__card">
            <h1 class="ag-auth__title">Lupa Kata Sandi</h1>
            <p class="ag-auth__subtitle">
                Masukkan email yang kamu pakai daftar. Kami kirim tautan untuk mengatur ulang kata sandimu.
            </p>

            {{-- Tidak ada pengecekan "email tidak ditemukan" di sisi klien atau
                 server yang ditampilkan berbeda dari kasus berhasil — lihat
                 catatan di PasswordResetController::sendResetLink(). --}}
            <form method="POST" action="{{ route('storefront.password.email') }}" class="ag-auth__form" data-loading-title="Mengirim tautan reset...">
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

                <x-turnstile-widget action="customer_forgot_password" />

                <button type="submit" class="ag-btn ag-btn--primary ag-btn--block ag-btn--lg">Kirim Tautan Reset</button>
            </form>

            <p class="ag-auth__footer">
                Sudah ingat kata sandimu?
                <a href="{{ route('storefront.login') }}">Masuk di sini</a>
            </p>
        </div>
    </main>
@endsection
