@php
    $brandName     = config('storefront.brand', 'ALIGO');
    $isSuccess     = $transaction->status === \App\Models\VipTransaction::STATUS_SUCCESS;
    $wasPaid       = $transaction->payment_status === \App\Models\VipTransaction::PAY_PAID;
    $displayAmount = $transaction->payment_amount > 0 ? $transaction->payment_amount : $transaction->sell_price;
    $refundUrl     = $refundPolicyUrl ?? url('/refund-policy');

    $emailTitle    = ($isSuccess ? 'Top-Up Berhasil' : 'Top-Up Gagal') . ' — ' . $transaction->reference;
    $badge         = $isSuccess ? 'TOP-UP BERHASIL' : 'TOP-UP GAGAL';
    $badgeSubtitle = 'Status Pesanan';
    $preheaderText = $isSuccess
        ? 'Pesanan ' . $transaction->reference . ' telah berhasil diproses oleh ' . $brandName . '.'
        : 'Pesanan ' . $transaction->reference . ' gagal diproses. Lihat informasi tindak lanjut dan refund di dalam email ini.';
    $waMessage     = $isSuccess
        ? "Halo {$brandName}, saya ingin menanyakan pesanan dengan nomor referensi {$transaction->reference}."
        : "Halo {$brandName}, pesanan saya dengan nomor referensi {$transaction->reference} gagal diproses. Mohon bantuan proses refund atau tindak lanjutnya.";
@endphp

@extends('emails.layouts.base')

@section('content')
    <p style="margin:0;">Halo <strong style="color:#F5F5F5;">{{ $transaction->buyer_name }}</strong>,</p>

    @if ($isSuccess)
        <p style="margin:10px 0 0 0;color:#B7B4B4;">
            Kabar baik! Top-up untuk pesanan <strong style="color:#F5F5F5;">{{ $transaction->reference }}</strong> telah berhasil diproses.
            Terima kasih telah bertransaksi di {{ $brandName }}.
        </p>
    @else
        <p style="margin:10px 0 0 0;color:#B7B4B4;">
            Mohon maaf, pesanan <strong style="color:#F5F5F5;">{{ $transaction->reference }}</strong> tidak dapat diselesaikan karena
            terjadi kendala pemrosesan dari pihak penyedia layanan.
        </p>
    @endif

    <p style="margin:22px 0 8px 0;font-size:11px;font-weight:700;letter-spacing:1px;color:#C6C62A;">DETAIL TRANSAKSI</p>
    <table role="presentation" class="dtable" cellpadding="0" cellspacing="0">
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
        @if ($transaction->last_status_at)
            <tr>
                <td class="stack k">Waktu Konfirmasi</td>
                <td class="stack stack-val v">{{ $transaction->last_status_at->translatedFormat('d F Y, H:i') }} WIB</td>
            </tr>
        @endif
        <tr>
            <td class="stack k">Status</td>
            <td class="stack stack-val v">
                <span class="badge {{ $isSuccess ? 'badge-success' : 'badge-error' }}">{{ $isSuccess ? 'Top-Up Berhasil' : 'Top-Up Gagal' }}</span>
            </td>
        </tr>
        <tr class="total">
            <td class="stack k" style="color:#F5F5F5;">Total</td>
            <td class="stack stack-val v">Rp{{ number_format($displayAmount, 0, ',', '.') }}</td>
        </tr>
    </table>

    @if ($isSuccess)
        @include('emails.partials.fulfillment-result', ['result' => $result, 'includeSecrets' => $includeSecrets])
    @endif

    @if (!$isSuccess)
        <div class="panel" style="margin-top:20px;border-color:#B42D6C;background-color:#2E1120;">
            <p style="margin:0;font-size:12px;font-weight:700;letter-spacing:0.8px;color:#F9A8D4;">INFORMASI REFUND &amp; TINDAK LANJUT</p>
            <p style="margin:8px 0 0 0;font-size:13.5px;line-height:1.6;color:#F5F5F5;">
                @if ($wasPaid)
                    Pembayaran Anda sudah tercatat oleh sistem. Dana Anda aman dan akan kami tindak lanjuti untuk proses
                    <strong style="color:#FFFFFF;">pengembalian dana (refund)</strong> sesuai
                    <a href="{{ $refundUrl }}" target="_blank" style="color:#C6C62A;text-decoration:underline;">Kebijakan Refund {{ $brandName }}</a>.
                @else
                    Tidak ada dana yang dipotong untuk pesanan gagal yang belum terbayar. Jika Anda merasa sudah melakukan pembayaran,
                    hubungi tim kami dengan menyertakan nomor referensi di atas.
                @endif
            </p>
            <p style="margin:8px 0 0 0;font-size:13px;line-height:1.6;color:#E2E8F0;">
                Silakan hubungi tim dukungan kami melalui tombol WhatsApp di bawah dengan menyertakan nomor referensi
                <strong style="color:#FFFFFF;">{{ $transaction->reference }}</strong> agar proses verifikasi refund lebih cepat.
            </p>
        </div>
    @endif

    @if ($isSuccess && $result['type'] !== 'STATUS_ONLY')
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="btn cta-btn" style="margin:22px 0 0 0;">
            <tr>
                <td align="center" style="border-radius:8px;background-color:#C6C62A;">
                    <a href="{{ $resultUrl }}" target="_blank" style="color:#10242C;text-decoration:none;">Lihat Hasil Pesanan</a>
                </td>
            </tr>
        </table>
    @endif

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="btn cta-btn" style="margin:14px 0 0 0;">
        <tr>
            <td align="center" style="border-radius:8px;background-color:#C6C62A;">
                <a href="{{ $invoiceUrl }}" target="_blank" style="color:#10242C;text-decoration:none;">Lihat Detail Pesanan</a>
            </td>
        </tr>
    </table>
@endsection
