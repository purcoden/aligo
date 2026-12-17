@php
    $brandName     = config('storefront.brand', 'ALIGO');
    $isDone        = $transaction->status === \App\Models\VipTransaction::STATUS_SUCCESS;
    $methodLabel   = $paymentMethodLabel ?? \App\Support\TransactionalMailIdempotency::paymentMethodLabel($transaction);
    $paidAmount    = $transaction->payment_amount > 0 ? $transaction->payment_amount : $transaction->sell_price;
    $statusUrl     = $invoiceUrl ?? route('storefront.invoices.search', ['reference' => $transaction->reference]);
    $emailTitle    = 'Pembayaran Berhasil — ' . $transaction->reference;
    $badge         = 'PEMBAYARAN BERHASIL';
    $badgeSubtitle = 'Pesanan Sedang Diproses';
    $preheaderText = 'Pembayaran Rp' . number_format($paidAmount, 0, ',', '.') . ' untuk pesanan ' . $transaction->reference . ' telah terverifikasi. Top-up Anda sedang diproses.';
    $waMessage     = "Halo {$brandName}, saya ingin menanyakan status pesanan dengan nomor referensi {$transaction->reference}.";
@endphp

@extends('emails.layouts.base')

@section('content')
    <p style="margin:0;">Halo <strong style="color:#F5F5F5;">{{ $transaction->buyer_name }}</strong>,</p>
    <p style="margin:10px 0 0 0;color:#B7B4B4;">
        Pembayaran Anda untuk pesanan <strong style="color:#F5F5F5;">{{ $transaction->reference }}</strong> telah kami terima dan tervalidasi.
        Pesanan Anda kini sedang diproses secara otomatis oleh sistem {{ $brandName }}.
    </p>

    <p style="margin:22px 0 8px 0;font-size:11px;font-weight:700;letter-spacing:1px;color:#C6C62A;">DETAIL PEMBAYARAN</p>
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
        <tr>
            <td class="stack k">Metode Pembayaran</td>
            <td class="stack stack-val v">{{ $methodLabel }}</td>
        </tr>
        @if ($transaction->paid_at)
            <tr>
                <td class="stack k">Waktu Pembayaran</td>
                <td class="stack stack-val v">{{ $transaction->paid_at->translatedFormat('d F Y, H:i') }} WIB</td>
            </tr>
        @endif
        <tr>
            <td class="stack k">Status</td>
            <td class="stack stack-val v">
                <span class="badge badge-success">{{ $isDone ? 'Top-Up Berhasil' : 'Pembayaran Berhasil' }}</span>
            </td>
        </tr>
        <tr class="total">
            <td class="stack k" style="color:#F5F5F5;">Total Dibayar</td>
            <td class="stack stack-val v">Rp{{ number_format($paidAmount, 0, ',', '.') }}</td>
        </tr>
    </table>

    @if (!$isDone)
        <p style="margin:18px 0 0 0;color:#B7B4B4;">
            Proses pengisian biasanya selesai dalam hitungan detik hingga beberapa menit. Kami akan mengirimkan email
            pemberitahuan kembali setelah top-up selesai diproses.
        </p>
    @else
        <p style="margin:18px 0 0 0;color:#B7B4B4;">
            Pesanan Anda telah berhasil diselesaikan. Terima kasih telah bertransaksi di {{ $brandName }}.
        </p>
    @endif

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="btn cta-btn" style="margin:22px 0 0 0;">
        <tr>
            <td align="center" style="border-radius:8px;background-color:#C6C62A;">
                <a href="{{ $statusUrl }}" target="_blank" style="color:#10242C;text-decoration:none;">Lihat Status Pesanan</a>
            </td>
        </tr>
    </table>
@endsection
