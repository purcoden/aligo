@php
    $brandName     = config('storefront.brand', 'ALIGO');
    $emailTitle    = 'Reset Kata Sandi — ' . $brandName;
    $badge         = 'RESET KATA SANDI';
    $badgeSubtitle = 'Keamanan Akun';
    $preheaderText = 'Permintaan reset kata sandi akun ' . $brandName . ' Anda. Berlaku selama ' . $expire . ' menit.';
    $waMessage     = "Halo {$brandName}, saya butuh bantuan terkait reset kata sandi akun saya.";
@endphp

@extends('emails.layouts.base')

@section('content')
    <p style="margin:0;">Halo <strong style="color:#F5F5F5;">{{ $name }}</strong>,</p>
    <p style="margin:10px 0 0 0;color:#B7B4B4;">
        Kami menerima permintaan untuk mengatur ulang kata sandi akun {{ $brandName }} Anda.
        Klik tombol di bawah ini untuk membuat kata sandi baru.
    </p>

    <div class="panel" style="margin-top:18px;">
        <p style="margin:0;font-size:12px;font-weight:700;letter-spacing:0.8px;color:#C6C62A;">STATUS PERMINTAAN</p>
        <p style="margin:8px 0 0 0;">
            <span class="badge badge-info">Berlaku {{ $expire }} Menit</span>
        </p>
        <p style="margin:10px 0 0 0;font-size:13px;color:#B7B4B4;">
            Demi keamanan akun, tautan reset hanya dapat digunakan satu kali dan otomatis kedaluwarsa setelah
            <strong style="color:#F5F5F5;">{{ $expire }} menit</strong>.
        </p>
    </div>

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="btn cta-btn" style="margin:22px 0 0 0;">
        <tr>
            <td align="center" style="border-radius:8px;background-color:#C6C62A;">
                <a href="{{ $url }}" target="_blank" style="color:#10242C;text-decoration:none;">Atur Ulang Kata Sandi</a>
            </td>
        </tr>
    </table>

    <p style="margin:18px 0 0 0;color:#B7B4B4;font-size:12px;word-break:break-all;">
        Jika tombol di atas tidak berfungsi, salin dan buka tautan berikut di browser Anda:<br>
        <a href="{{ $url }}" target="_blank" style="color:#C6C62A;">{{ $url }}</a>
    </p>
    <p style="margin:12px 0 0 0;color:#B7B4B4;font-size:13px;">
        Jika Anda tidak merasa mengajukan permintaan ini, abaikan email ini — kata sandi akun Anda tidak akan berubah.
    </p>
@endsection
