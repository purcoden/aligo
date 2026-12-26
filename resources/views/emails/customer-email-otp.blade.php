@php
    $brandName     = $brand ?? config('storefront.brand', 'ALIGO');
    $emailTitle    = ($isChange ? 'Verifikasi Email Baru' : 'Kode Verifikasi Email') . ' — ' . $brandName;
    $badge         = 'VERIFIKASI EMAIL';
    $badgeSubtitle = 'Keamanan Akun';
    $preheaderText = "Kode verifikasi email {$brandName} kamu berlaku {$ttl} menit.";
@endphp

@extends('emails.layouts.base')

@section('content')
    <p style="margin:0;">Halo <strong style="color:#F5F5F5;">{{ $name }}</strong>,</p>

    <p style="margin:10px 0 0 0;color:#B7B4B4;">
        @if ($isChange)
            Gunakan kode verifikasi berikut untuk mengonfirmasi alamat email baru pada akun {{ $brandName }} kamu:
        @else
            Gunakan kode verifikasi berikut untuk menyelesaikan verifikasi email akun {{ $brandName }} kamu:
        @endif
    </p>

    <div class="panel" style="margin-top:18px;border-color:#C6C62A;background-color:#0B1E30;text-align:center;">
        <p style="margin:0;font-size:11px;font-weight:700;letter-spacing:1px;color:#C6C62A;">KODE OTP VERIFIKASI</p>
        <p class="code-otp" style="margin:10px 0 0 0;font-family:'Courier New',Courier,monospace;font-size:32px;font-weight:800;letter-spacing:8px;color:#F5F5F5;user-select:all;-webkit-user-select:all;">
            {{ $code }}
        </p>
        <p style="margin:8px 0 0 0;font-size:11.5px;line-height:1.5;color:#94A3B8;">
            Pilih atau tekan dan tahan kode untuk menyalin.
        </p>
    </div>

    <p style="margin:16px 0 0 0;font-size:13.5px;line-height:1.6;color:#CBD5E1;">
        Kode berlaku <strong style="color:#F5F5F5;">{{ $ttl }} menit</strong> dan hanya dapat digunakan satu kali.
        <strong style="color:#F5F5F5;">Jangan bagikan kode ini kepada siapa pun</strong>, termasuk pihak yang mengaku dari {{ $brandName }}.
    </p>

    <p style="margin:10px 0 0 0;font-size:13px;line-height:1.6;color:#94A3B8;">
        Jika kamu tidak merasa meminta kode ini, kamu bisa mengabaikan email ini dengan aman.
    </p>
@endsection
