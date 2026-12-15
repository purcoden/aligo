@php
    $emailTitle = 'Tindakan Manual Diperlukan — ' . $transaction->reference;
    $badge = 'PERLU TINDAKAN';
    $badgeSubtitle = 'Notifikasi Internal';
    $preheaderText = 'Provider menolak pesanan ' . $transaction->reference . ' meski sudah dibayar pelanggan.';
@endphp

@extends('emails.layouts.base')

@section('content')
    <p style="margin:0 0 16px 0;color:#b6c3d4;">
        Pembayaran pelanggan sudah diverifikasi, tetapi <strong style="color:#ffffff;">provider menolak pesanan ini</strong>.
        Saldo provider tidak terpotong. Pesanan pelanggan menggantung dan butuh keputusan manual: coba kirim ulang setelah
        masalah teratasi, atau proses refund.
    </p>

    <table role="presentation" class="dtable" cellpadding="0" cellspacing="0">
        <tr>
            <td class="stack k">No. Referensi</td>
            <td class="stack stack-val v">{{ $transaction->reference }}</td>
        </tr>
        <tr>
            <td class="stack k">Pelanggan</td>
            <td class="stack stack-val v">{{ $transaction->buyer_name }}</td>
        </tr>
        <tr>
            <td class="stack k">Email</td>
            <td class="stack stack-val v">{!! str_replace(['@', '.'], ['<wbr>@', '<wbr>.'], e($transaction->customer_email ?: '-')) !!}</td>
        </tr>
        <tr>
            <td class="stack k">WhatsApp</td>
            <td class="stack stack-val v">{{ $transaction->customer_phone ?: '-' }}</td>
        </tr>
        <tr>
            <td class="stack k">Layanan</td>
            <td class="stack stack-val v">{{ \App\Support\ServiceLabel::clean($transaction->service_name) }} ({{ strtoupper($transaction->kind) }})</td>
        </tr>
        <tr>
            <td class="stack k">Tujuan</td>
            <td class="stack stack-val v">{{ $transaction->target }}{{ $transaction->display_zone ? ' (Server: ' . $transaction->display_zone . ')' : '' }}</td>
        </tr>
        <tr class="total">
            <td class="stack k" style="color:#ffffff;">Jumlah Dibayar Pelanggan</td>
            <td class="stack stack-val v">Rp{{ number_format($transaction->sell_price, 0, ',', '.') }}</td>
        </tr>
    </table>

    <div class="panel">
        <span class="badge badge-error">Alasan Penolakan Provider</span>
        <p style="color:#e2e8f0;">{{ $reason }}</p>
    </div>

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="btn cta-btn" style="margin:22px 0 0 0;">
        <tr>
            <td align="center" style="border-radius:8px;background:#6366f1;">
                <a href="{{ route('transactions.index') }}" target="_blank">Buka Panel Transaksi</a>
            </td>
        </tr>
    </table>
@endsection
