@extends('store.layouts.bare', ['bodyClass' => 'ag-auth-page'])

@section('title', 'Masuk — ALIGO')
@section('description', 'Masuk ke akun ALIGO untuk mulai top up game favoritmu.')
@section('robots', 'noindex,nofollow')

@push('head')
    @include('store.partials.auth-brand-styles')
@endpush

@section('content')
    <main class="ag-auth">
        @if (session('status'))
            <div class="ag-toast page-toast">
                <x-ag-icon name="info" />
                <span>{{ session('status') }}</span>
            </div>
        @endif

        <div class="ag-auth__card">
            <h1 class="ag-auth__title">Masuk</h1>
            <p class="ag-auth__subtitle">Masuk untuk mulai top up game favoritmu.</p>

            <form method="POST" action="{{ route('storefront.login.submit') }}" class="ag-auth__form" data-loading-title="Sedang masuk...">
                @csrf

                <label class="ag-field">
                    <span class="ag-field__label">Email, username, atau no. WhatsApp</span>
                    <input id="login" name="login" type="text" class="ag-input" required autofocus
                        value="{{ old('login') }}" placeholder="Masukkan email, username, atau nomor WhatsApp">
                </label>

                <label class="ag-field">
                    <span class="ag-field__label-row">
                        <span class="ag-field__label">Kata sandi</span>
                        <a href="{{ route('storefront.password.request') }}" class="ag-field__aside-link">Lupa kata
                            sandi?</a>
                    </span>
                    <span class="ag-input-wrap">
                        <input id="password" name="password" type="password" class="ag-input" autocomplete="current-password" required
                            placeholder="Masukkan kata sandi" data-role="password">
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

                @if ($errors->any())
                    <p class="ag-form-error" role="alert">
                        <x-ag-icon name="info" />
                        {{ $errors->first() }}
                    </p>
                @endif

                <x-turnstile-widget action="customer_login" />

                <button type="submit" class="ag-btn ag-btn--primary ag-btn--block ag-btn--lg">Masuk</button>
            </form>

            <p class="ag-auth__footer">
                Belum punya akun?
                <a href="{{ route('storefront.register') }}">Daftar di sini</a>
            </p>
        </div>
    </main>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/auth-form.js') }}"></script>
@endpush
