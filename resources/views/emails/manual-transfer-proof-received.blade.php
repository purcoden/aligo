@php
    $emailTitle = 'Konfirmasi Pembayaran Diterima — ' . $transaction->reference;
    $badge = 'MENUNGGU VERIFIKASI';
    $badgeSubtitle = 'Konfirmasi Transfer';
    $preheaderText = 'Konfirmasi pembayaran untuk pesanan ' . $transaction->reference . ' sudah kami terima dan sedang diperiksa admin.';
    $waMessage = "Halo FAVOR, saya ingin menanyakan status verifikasi transfer untuk pesanan {$transaction->reference}.";
@endphp

@extends('emails.layouts.base')

@section('content')
    <p style="margin:0;">Halo <strong style="color:#ffffff;">{{ $transaction->buyer_name }}</strong>,</p>
    <p style="margin:10px 0 0 0;color:#b6c3d4;">
        Terima kasih. Konfirmasi pembayaran untuk pesanan <strong style="color:#ffffff;">{{ $transaction->reference }}</strong>
        sudah kami terima dan sedang diperiksa admin.
    </p>

    @if ($transaction->is_late_payment)
        <p style="margin:10px 0 0 0;color:#b6c3d4;">
            Bukti pembayaran Anda diterima setelah batas waktu, sehingga admin memeriksanya secara manual. Pesanan
            diproses setelah dana dipastikan masuk.
        </p>
    @endif

    <table role="presentation" class="dtable" cellpadding="0" cellspacing="0" style="margin-top:16px;">
        <tr>
            <td class="stack k">Layanan</td>
            <td class="stack stack-val v">{{ \App\Support\ServiceLabel::clean($transaction->service_name) }}</td>
        </tr>
        <tr>
            <td class="stack k">Tujuan</td>
            <td class="stack stack-val v">{{ $transaction->target }}{{ $transaction->display_zone ? ' (Server: ' . $transaction->display_zone . ')' : '' }}</td>
        </tr>
        @if ($transaction->payment_unique_code)
            <tr>
                <td class="stack k">Kode unik</td>
                <td class="stack stack-val v">+Rp{{ number_format($transaction->payment_unique_code, 0, ',', '.') }}</td>
            </tr>
        @endif
        <tr class="total">
            <td class="stack k" style="color:#ffffff;">Tagihan</td>
            <td class="stack stack-val v">Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }}</td>
        </tr>
        <tr>
            <td class="stack k">Status</td>
            <td class="stack stack-val v">
                <span class="badge badge-pending">Menunggu Verifikasi</span>
            </td>
        </tr>
    </table>

    <p style="margin:20px 0 8px 0;font-size:11px;font-weight:bold;letter-spacing:1px;color:#b6c3d4;">DATA YANG ANDA KIRIM</p>
    <table role="presentation" class="dtable" cellpadding="0" cellspacing="0">
        <tr>
            <td class="stack k">Nama pengirim</td>
            <td class="stack stack-val v">{{ $transaction->transfer_sender_name ?: '-' }}</td>
        </tr>
        <tr>
            <td class="stack k">Bank / e-wallet</td>
            <td class="stack stack-val v">{{ $transaction->transfer_sender_bank ?: '-' }}</td>
        </tr>
        <tr>
            <td class="stack k">Nominal ditransfer</td>
            <td class="stack stack-val v">Rp{{ number_format((int) $transaction->transfer_amount, 0, ',', '.') }}</td>
        </tr>
        <tr>
            <td class="stack k">Tanggal transfer</td>
            <td class="stack stack-val v">{{ optional($transaction->transferred_at)->translatedFormat('d F Y') ?: '-' }}</td>
        </tr>
        <tr>
            <td class="stack k">Waktu konfirmasi</td>
            <td class="stack stack-val v">{{ optional($transaction->payment_proof_uploaded_at)->translatedFormat('d F Y, H:i') }} WIB</td>
        </tr>
    </table>

    @if ($transaction->transfer_difference !== null && $transaction->transfer_difference !== 0)
        <p style="margin:16px 0 0 0;color:#b6c3d4;">
            Catatan: nominal yang Anda tulis berbeda {{ $transaction->transfer_difference > 0 ? 'lebih' : 'kurang' }}
            Rp{{ number_format(abs($transaction->transfer_difference), 0, ',', '.') }} dari tagihan. Admin akan
            memeriksa dana yang masuk ke rekening kami terlebih dahulu sebelum memutuskan, jadi tidak perlu mengirim
            ulang konfirmasi kecuali memang ada yang keliru.
        </p>
    @endif

    <p style="margin:16px 0 0 0;color:#b6c3d4;">
        Bukti pembayaran sudah kami terima dan sedang diperiksa oleh admin. Proses verifikasi biasanya memerlukan
        waktu yang tidak dapat dipastikan. Setelah disetujui, pesanan akan diteruskan ke proses berikutnya dan Anda akan diberi tahu.
    </p>

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="btn cta-btn" style="margin:22px 0 0 0;">
        <tr>
            <td align="center" style="border-radius:8px;background:#6366f1;">
                <a href="{{ $statusUrl }}" target="_blank">Lihat Status Pesanan</a>
            </td>
        </tr>
    </table>

    <p style="margin:16px 0 0 0;font-size:12px;color:#8a9ab0;">
        Ada data yang keliru? Buka tautan di atas dan kirim ulang konfirmasi selama admin belum memutuskan.
    </p>
@endsection
