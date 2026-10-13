{{--
    Kartu verifikasi kode OTP (dipakai halaman daftar/login dan halaman ganti email).

    Aturan halaman ini:
      - Membuka halaman TIDAK mengirim kode. Kode baru hanya lewat tombol "Kirim ulang"
        (POST) yang jedanya dikendalikan server (cooldown bertahap) dan dihitung mundur
        di sini oleh assets/js/otp-form.js (tombol nonaktif sampai jeda habis).
      - Mengingatkan memeriksa Spam/Junk dan tab Promotions serta ketepatan alamat email,
        tanpa menjanjikan email pasti masuk Inbox.

    Variabel: $email, $status (has_code, expires_in, resend_in, locked_for), $ttl, $length,
              $verifyUrl, $resendUrl, $changeUrl, $changeLabel, $replyTo.
--}}
@php
    $resendIn   = (int) ($status['resend_in'] ?? 0);
    $expiresIn  = (int) ($status['expires_in'] ?? 0);
    $lockedFor  = (int) ($status['locked_for'] ?? 0);
    $resendWait = max($resendIn, $lockedFor);
    $changeLabel = $changeLabel ?? 'Salah email? Ubah';
@endphp

<div class="ag-otp" data-js="otp-form">
    @if (session('otp_notice'))
        <p class="ag-otp__notice" role="status">
            <x-ag-icon name="info" /> {{ session('otp_notice') }}
        </p>
    @endif

    <p class="ag-otp__lead">
        Kami mengirim kode {{ $length }} digit ke
        <strong class="ag-otp__email">{{ $email }}</strong>.
        Kode berlaku {{ $ttl }} menit.
    </p>

    <form method="POST" action="{{ $verifyUrl }}" class="ag-auth__form" data-loading-title="Memeriksa kode...">
        @csrf

        <label class="ag-field">
            <span class="ag-field__label">Kode verifikasi</span>
            <input id="otp-code" name="code" type="text" class="ag-input ag-otp__input"
                   inputmode="numeric" pattern="[0-9]*" autocomplete="one-time-code"
                   maxlength="{{ $length + 2 }}" required autofocus
                   placeholder="{{ str_repeat('•', $length) }}" aria-describedby="otp-help otp-error"
                   data-role="otp-input" data-length="{{ $length }}">
        </label>

        <p class="ag-form-error" id="otp-error" role="alert" @if (! $errors->any()) hidden @endif>
            @if ($errors->any())
                <x-ag-icon name="info" /> {{ $errors->first('code') ?: $errors->first() }}
            @endif
        </p>

        <p class="ag-otp__timer" id="otp-help" aria-live="polite">
            @if ($expiresIn > 0)
                Kode berlaku <span data-role="otp-expires" data-seconds="{{ $expiresIn }}">{{ gmdate('i:s', $expiresIn) }}</span> lagi.
            @elseif ($status['has_code'] ?? false)
                Kode sudah kedaluwarsa. Kirim ulang untuk mendapatkan kode baru.
            @else
                Belum ada kode aktif. Kirim ulang untuk mendapatkan kode.
            @endif
        </p>

        <button type="submit" class="ag-btn ag-btn--primary ag-btn--block ag-btn--lg">Verifikasi</button>
    </form>

    <form method="POST" action="{{ $resendUrl }}" class="ag-otp__resend" data-loading-title="Mengirim kode...">
        @csrf
        <button type="submit" class="ag-btn ag-btn--ghost ag-btn--block" data-role="otp-resend"
                data-seconds="{{ $resendWait }}" @if ($resendWait > 0) disabled @endif>
            @if ($resendWait > 0)
                Kirim ulang kode dalam <span data-role="otp-resend-timer">{{ gmdate('i:s', $resendWait) }}</span>
            @else
                Kirim ulang kode
            @endif
        </button>
    </form>

    <div class="ag-otp__tips">
        <p class="ag-otp__tips-title">Belum menerima kode?</p>
        <ul>
            <li>Periksa folder <strong>Spam/Junk</strong> dan tab <strong>Promotions</strong> di emailmu.</li>
            <li>Pastikan alamat email di atas benar. Jika salah, <strong>ubah email</strong> di bawah.</li>
            <li>Email bisa tertunda beberapa menit. Tunggu hitung mundur selesai sebelum meminta kode baru.</li>
            <li>Masih belum sampai? Hubungi kami di {{ $replyTo }} atau lewat WhatsApp admin.</li>
        </ul>
    </div>

    <form method="POST" action="{{ $changeUrl }}" class="ag-otp__change">
        @csrf
        <button type="submit" class="ag-otp__link">{{ $changeLabel }}</button>
    </form>
</div>
