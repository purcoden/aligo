@php
    $emailTitle = 'Reset Kata Sandi — ' . config('app.name');
    $badge = 'RESET KATA SANDI';
    $badgeSubtitle = 'Keamanan Akun';
    $preheaderText = 'Permintaan reset kata sandi akun ' . config('app.name') . ' Anda.';
    $waMessage = 'Halo FAVOR, saya butuh bantuan terkait reset kata sandi akun saya.';
@endphp

@extends('emails.layouts.base')

@section('content')
    <p style="margin:0;">Halo <strong style="color:#ffffff;">{{ $name }}</strong>,</p>
    <p style="margin:10px 0 0 0;color:#b6c3d4;">
        Kami menerima permintaan untuk mengatur ulang kata sandi akun {{ config('app.name') }} Anda.
    </p>

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="btn cta-btn" style="margin:22px 0 0 0;">
        <tr>
            <td align="center" style="border-radius:8px;background:#6366f1;">
                <a href="{{ $url }}" target="_blank">Atur Ulang Kata Sandi</a>
            </td>
        </tr>
    </table>

    <p style="margin:18px 0 0 0;color:#b6c3d4;">
        Tautan ini berlaku selama <strong style="color:#ffffff;">{{ $expire }} menit</strong> sejak email ini dikirim.
    </p>
    <p style="margin:10px 0 0 0;color:#94a3b8;font-size:12px;word-break:break-all;">
        Jika tombol di atas tidak berfungsi, salin dan buka tautan berikut di browser Anda:<br>
        <a href="{{ $url }}" target="_blank" style="color:#e5b038;">{{ $url }}</a>
    </p>
    <p style="margin:10px 0 0 0;color:#b6c3d4;">
        Jika Anda tidak merasa meminta ini, abaikan email ini — kata sandi akun Anda tidak akan berubah.
    </p>
@endsection
