@php
    $isSuccess = $transaction->status === \App\Models\VipTransaction::STATUS_SUCCESS;
    $emailTitle = ($isSuccess ? 'Pesanan Berhasil' : 'Pesanan Gagal Diproses') . ' — ' . $transaction->reference;
    $badge = $isSuccess ? 'BERHASIL' : 'GAGAL';
    $badgeSubtitle = 'Status Pesanan';
    $preheaderText = 'Pesanan ' . $transaction->reference . ' ' . ($isSuccess ? 'sudah selesai diproses.' : 'tidak dapat diselesaikan.');
    $waMessage = $isSuccess
        ? "Halo Aligo, saya ingin menanyakan pesanan dengan nomor referensi {$transaction->reference}."
        : "Halo Aligo, pesanan saya dengan nomor referensi {$transaction->reference} gagal diproses. Mohon bantuannya.";
@endphp

@extends('emails.layouts.base')

@section('content')
    <p style="margin:0;">Halo <strong style="color:#ffffff;">{{ $transaction->buyer_name }}</strong>,</p>

    @if ($isSuccess)
        <p style="margin:10px 0 0 0;color:#b6c3d4;">Pesanan Anda sudah selesai diproses oleh sistem kami.</p>
    @else
        <p style="margin:10px 0 0 0;color:#b6c3d4;">Mohon maaf, pesanan Anda tidak dapat diselesaikan oleh sistem kami.</p>
    @endif

    <table role="presentation" class="dtable" cellpadding="0" cellspacing="0" style="margin-top:20px;">
        <tr>
            <td class="stack k">No. Referensi</td>
            <td class="stack stack-val v">{{ $transaction->reference }}</td>
        </tr>
        <tr>
            <td class="stack k">Layanan</td>
            <td class="stack stack-val v">{{ \App\Support\ServiceLabel::clean($transaction->service_name) }}</td>
        </tr>
        <tr>
            <td class="stack k">Tujuan</td>
            <td class="stack stack-val v">{{ $transaction->target }}{{ $transaction->display_zone ? ' (Server: ' . $transaction->display_zone . ')' : '' }}</td>
        </tr>
        <tr>
            <td class="stack k">Diselesaikan</td>
            <td class="stack stack-val v">{{ optional($transaction->last_status_at)->translatedFormat('d F Y, H:i') }} WIB</td>
        </tr>
        <tr class="total">
            <td class="stack k" style="color:#ffffff;">Jumlah</td>
            <td class="stack stack-val v">Rp{{ number_format($transaction->sell_price, 0, ',', '.') }}</td>
        </tr>
        <tr>
            <td class="stack k">Status</td>
            <td class="stack stack-val v">
                <span class="badge {{ $isSuccess ? 'badge-success' : 'badge-error' }}">{{ $isSuccess ? 'Berhasil' : 'Gagal' }}</span>
            </td>
        </tr>
    </table>

    @if ($isSuccess && filled($transaction->note))
        <p style="margin:18px 0 6px 0;"><strong style="color:#ffffff;">Catatan pesanan:</strong></p>
        <div class="panel" style="font-size:13px;color:#cbd5e1;white-space:pre-line;">{{ $transaction->note }}</div>

        @if ($isSuccess)
            <p style="margin:14px 0 0 0;color:#b6c3d4;">
                Simpan catatan di atas. Untuk produk berupa voucher, kode akun, atau data login, isi catatan tersebut
                adalah barang yang Anda beli — kami tidak menyimpan salinan yang bisa dikirim ulang di kemudian hari.
            </p>
        @endif
    @endif

    @if (!$isSuccess)
        <p style="margin:18px 0 0 0;color:#b6c3d4;">
            Dana akan kami tindaklanjuti sesuai kondisi pesanan. Hubungi kami lewat tombol WhatsApp di bawah dengan
            menyertakan nomor referensi di atas agar prosesnya lebih cepat.
        </p>
    @endif

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="btn cta-btn" style="margin:22px 0 0 0;">
        <tr>
            <td align="center" style="border-radius:8px;background:#6366f1;">
                <a href="{{ $invoiceUrl }}" target="_blank">Lihat Detail Pesanan</a>
            </td>
        </tr>
    </table>
@endsection
