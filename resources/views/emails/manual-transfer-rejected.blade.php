@php
    $emailTitle = 'Bukti Transfer Ditolak — ' . $transaction->reference;
    $badge = 'DITOLAK';
    $badgeSubtitle = 'Konfirmasi Transfer';
    $preheaderText = 'Bukti transfer untuk pesanan ' . $transaction->reference . ' belum bisa kami verifikasi.';
    $waMessage = "Halo Aligo, bukti transfer saya untuk pesanan {$transaction->reference} ditolak dengan alasan: \"{$reason}\". Mohon bantuannya.";
@endphp

@extends('emails.layouts.base')

@section('content')
    <p style="margin:0;">Halo <strong style="color:#ffffff;">{{ $transaction->buyer_name }}</strong>,</p>
    <p style="margin:10px 0 0 0;color:#b6c3d4;">
        Mohon maaf, bukti transfer yang Anda kirim untuk pesanan berikut belum bisa kami verifikasi.
    </p>

    <table role="presentation" class="dtable" cellpadding="0" cellspacing="0" style="margin-top:16px;">
        <tr>
            <td class="stack k">No. Referensi</td>
            <td class="stack stack-val v">{{ $transaction->reference }}</td>
        </tr>
        <tr>
            <td class="stack k">Layanan</td>
            <td class="stack stack-val v">{{ \App\Support\ServiceLabel::clean($transaction->service_name) }}</td>
        </tr>
    </table>

    <div class="panel">
        <span class="badge badge-error">Alasan Ditolak</span>
        <p style="color:#e2e8f0;">{{ $reason }}</p>
    </div>

    <p style="margin:18px 0 0 0;color:#b6c3d4;">
        Pesanan ini kami batalkan. Bila Anda merasa ini keliru, atau sudah benar-benar mentransfer sejumlah yang
        diminta, silakan hubungi kami lewat tombol WhatsApp di bawah dengan menyertakan nomor referensi di atas. Anda
        juga bisa membuat pesanan baru dan memilih ulang metode pembayaran.
    </p>
@endsection
