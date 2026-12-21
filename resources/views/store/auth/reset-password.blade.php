@extends('store.layouts.bare')

@section('title', 'Atur Ulang Kata Sandi — ALIGO')
@section('description', 'Buat kata sandi baru untuk akun ALIGO kamu.')

@push('head')
    <meta name="robots" content="noindex,nofollow">
@endpush

@section('content')
    <main class="ag-auth">
        <div class="ag-auth__card">
            <h1 class="ag-auth__title">Atur Ulang Kata Sandi</h1>
            <p class="ag-auth__subtitle">Masukkan kata sandi baru untuk akunmu.</p>

            <form method="POST" action="{{ route('storefront.password.update') }}" class="ag-auth__form" data-loading-title="Menyimpan kata sandi baru...">
                @csrf

                {{-- token & email dari link email — tersembunyi, bukan diisi
                     ulang oleh pelanggan. Kalau linknya diakses tanpa keduanya
                     (di-copy-paste tidak lengkap, dsb), server yang menolak
                     lewat validasi 'required', bukan JS di sini. --}}
                <input type="hidden" name="token" value="{{ $token }}">

                <label class="ag-field">
                    <span class="ag-field__label">Alamat email</span>
                    <input id="email" name="email" type="email" class="ag-input" required
                        value="{{ old('email', $email) }}" placeholder="nama@email.com">
                </label>

                <label class="ag-field">
                    <span class="ag-field__label">Kata sandi baru</span>
                    <span class="ag-input-wrap">
                        <input id="password" name="password" type="password" class="ag-input" autocomplete="new-password" required minlength="8"
                            placeholder="Minimal 8 karakter" data-role="password" autofocus>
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
                    <span class="ag-field__label">Konfirmasi kata sandi baru</span>
                    <span class="ag-input-wrap">
                        <input id="password_confirmation" name="password_confirmation" type="password" class="ag-input"
                            autocomplete="new-password" required minlength="8" placeholder="Ulangi kata sandi baru" data-role="confirm-password">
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

                @if ($errors->any())
                    <p class="ag-form-error" role="alert">
                        <x-ag-icon name="info" />
                        {{ $errors->first() }}
                    </p>
                @endif

                <button type="submit" class="ag-btn ag-btn--primary ag-btn--block ag-btn--lg">Simpan Kata Sandi
                    Baru</button>
            </form>
        </div>
    </main>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/auth-form.js') }}"></script>
@endpush
