@extends('store.layouts.bare', ['bodyClass' => 'ag-auth-page'])

@section('title', 'Daftar — ALIGO')
@section('description', 'Daftar akun ALIGO untuk mulai top up game favoritmu.')

@section('robots', 'noindex,nofollow')

@push('head')
    @include('store.partials.auth-brand-styles')
@endpush

@section('content')
    <main class="ag-auth">
        <div class="ag-auth__card">
            <h1 class="ag-auth__title">Daftar</h1>
            <p class="ag-auth__subtitle">Buat akun untuk mulai top up game favoritmu.</p>

            @if ($errors->any())
                <div class="ag-notice-alert" role="alert">
                    <x-ag-icon name="info" />
                    <ul>
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('storefront.register.submit') }}" class="ag-auth__form" data-loading-title="Membuat akun...">
                @csrf

                <label class="ag-field">
                    <span class="ag-field__label">Nama lengkap</span>
                    <input id="name" name="name" type="text" class="ag-input" required
                        value="{{ old('name') }}" placeholder="Masukkan nama lengkap">
                </label>

                <label class="ag-field">
                    <span class="ag-field__label">Username</span>
                    <input id="username" name="username" type="text" class="ag-input" required
                        value="{{ old('username') }}" placeholder="Masukkan username">
                </label>

                <label class="ag-field">
                    <span class="ag-field__label">Alamat email</span>
                    <input id="email" name="email" type="email" class="ag-input" required
                        value="{{ old('email') }}" placeholder="Masukkan alamat email">
                </label>

                <label class="ag-field">
                    <span class="ag-field__label">No. WhatsApp</span>
                    <input id="phone" name="phone" type="tel" class="ag-input" required
                        value="{{ old('phone') }}" placeholder="Contoh: 081234567890">
                </label>

                <label class="ag-field">
                    <span class="ag-field__label">Kata sandi</span>
                    <span class="ag-input-wrap">
                        <input id="password" name="password" type="password" class="ag-input" autocomplete="new-password" required minlength="8"
                            placeholder="Minimal 8 karakter" data-role="password">
                        <button type="button" class="ag-input-toggle" data-role="password-toggle"
                            aria-label="Tampilkan kata sandi">
                            <svg class="icon-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path
                                    d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0" />
                                <circle cx="12" cy="12" r="3" />
                            </svg>
                            <svg class="icon-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path
                                    d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49" />
                                <path d="M14.084 14.158a3 3 0 0 1-4.242-4.242" />
                                <path
                                    d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143" />
                                <path d="m2 2 20 20" />
                            </svg>
                        </button>
                    </span>
                </label>

                <label class="ag-field">
                    <span class="ag-field__label">Konfirmasi kata sandi</span>
                    <span class="ag-input-wrap">
                        <input id="password_confirmation" name="password_confirmation" type="password" class="ag-input"
                            autocomplete="new-password" required minlength="8" placeholder="Ulangi kata sandi" data-role="confirm-password">
                        <button type="button" class="ag-input-toggle" data-role="confirm-password-toggle"
                            aria-label="Tampilkan kata sandi">
                            <svg class="icon-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path
                                    d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0" />
                                <circle cx="12" cy="12" r="3" />
                            </svg>
                            <svg class="icon-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path
                                    d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49" />
                                <path d="M14.084 14.158a3 3 0 0 1-4.242-4.242" />
                                <path
                                    d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143" />
                                <path d="m2 2 20 20" />
                            </svg>
                        </button>
                    </span>
                    <p class="ag-form-error" data-role="confirm-error" hidden></p>
                </label>

                <x-turnstile-widget action="customer_register" />

                <button type="submit" class="ag-btn ag-btn--primary ag-btn--block ag-btn--lg">Daftar</button>
            </form>

            <p class="ag-auth__footer">
                Sudah punya akun?
                <a href="{{ route('storefront.login') }}">Masuk di sini</a>
            </p>
        </div>
    </main>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/auth-form.js') }}"></script>
@endpush
