@extends('store.dashboard.layout')

@section('title', 'Profil — ALIGO')

@section('dashboard')
    <div class="ag-page__head ag-profile-head">
        <x-ag-avatar :customer="$customer" size="xl" />
        <div>
            <h1>Profil</h1>
            <p>{{ $customer->name }} · {{ '@' . $customer->username }}</p>
        </div>
    </div>

    {{-- Dua form terpisah dengan error bag masing-masing. Tanpa ini, gagal
         validasi di form sandi akan memunculkan pesan error di form profil
         juga — keduanya berbagi $errors yang sama. --}}
    <section class="ag-card ag-form-card">
        <h2 class="ag-section-title">Data akun</h2>

        <form method="POST" action="{{ route('storefront.dashboard.profile.update') }}" class="ag-auth__form" data-loading-title="Menyimpan profil...">
            @csrf
            @method('PUT')

            <label class="ag-field">
                <span class="ag-field__label">Nama lengkap</span>
                <input type="text" name="name" class="ag-input" required
                       value="{{ old('name', $customer->name) }}">
                @error('name', 'profile')<span class="ag-form-error">{{ $message }}</span>@enderror
            </label>

            <label class="ag-field">
                <span class="ag-field__label">Username</span>
                <input type="text" name="username" class="ag-input" required
                       value="{{ old('username', $customer->username) }}">
                @error('username', 'profile')<span class="ag-form-error">{{ $message }}</span>@enderror
            </label>

            <label class="ag-field">
                <span class="ag-field__label">Alamat email</span>
                <input type="email" name="email" class="ag-input" required
                       value="{{ old('email', $customer->email) }}">
                @error('email', 'profile')<span class="ag-form-error">{{ $message }}</span>@enderror
            </label>

            <label class="ag-field">
                <span class="ag-field__label">Kata sandi saat ini <small>(wajib bila mengganti email)</small></span>
                <input type="password" name="current_password_profile" class="ag-input" autocomplete="current-password">
                @error('current_password_profile', 'profile')<span class="ag-form-error">{{ $message }}</span>@enderror
            </label>

            <label class="ag-field">
                <span class="ag-field__label">No. WhatsApp</span>
                <input type="tel" name="phone" class="ag-input" required
                       value="{{ old('phone', $customer->phone) }}" placeholder="Contoh: 081234567890">
                @error('phone', 'profile')<span class="ag-form-error">{{ $message }}</span>@enderror
            </label>

            <button type="submit" class="ag-btn ag-btn--primary">Simpan perubahan</button>
        </form>
    </section>

    <section class="ag-card ag-form-card">
        <h2 class="ag-section-title">Ubah kata sandi</h2>

        <form method="POST" action="{{ route('storefront.dashboard.password.update') }}" class="ag-auth__form" data-loading-title="Memperbarui kata sandi...">
            @csrf
            @method('PUT')

            <label class="ag-field">
                <span class="ag-field__label">Kata sandi saat ini</span>
                <span class="ag-input-wrap">
                    <input type="password" name="current_password" class="ag-input" required
                           data-role="password" autocomplete="current-password">
                    <button type="button" class="ag-input-toggle" data-role="password-toggle"
                            aria-label="Tampilkan kata sandi">
                        <svg class="icon-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/></svg>
                        <svg class="icon-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49"/><path d="M14.084 14.158a3 3 0 0 1-4.242-4.242"/><path d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143"/><path d="m2 2 20 20"/></svg>
                    </button>
                </span>
                @error('current_password', 'password')<span class="ag-form-error">{{ $message }}</span>@enderror
            </label>

            <label class="ag-field">
                <span class="ag-field__label">Kata sandi baru</span>
                <span class="ag-input-wrap">
                    <input type="password" name="password" class="ag-input" required minlength="8"
                           data-role="confirm-password" autocomplete="new-password"
                           placeholder="Minimal 8 karakter">
                    <button type="button" class="ag-input-toggle" data-role="confirm-password-toggle"
                            aria-label="Tampilkan kata sandi">
                        <svg class="icon-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/></svg>
                        <svg class="icon-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49"/><path d="M14.084 14.158a3 3 0 0 1-4.242-4.242"/><path d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143"/><path d="m2 2 20 20"/></svg>
                    </button>
                </span>
                @error('password', 'password')<span class="ag-form-error">{{ $message }}</span>@enderror
            </label>

            <label class="ag-field">
                <span class="ag-field__label">Konfirmasi kata sandi baru</span>
                <input type="password" name="password_confirmation" class="ag-input" required minlength="8"
                       autocomplete="new-password" placeholder="Ulangi kata sandi baru">
            </label>

            <button type="submit" class="ag-btn ag-btn--primary">Ubah kata sandi</button>
        </form>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/auth-form.js') }}"></script>
@endpush
