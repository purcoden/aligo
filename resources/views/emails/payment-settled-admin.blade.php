@php
    $emailTitle = 'Pembayaran Lunas — ' . $transaction->reference;
    $badge = 'LUNAS';
    $badgeSubtitle = 'Notifikasi Internal';
    $preheaderText = 'Pesanan diteruskan ke provider untuk pesanan ' . $transaction->reference . '.';
@endphp

@extends('emails.layouts.base')

@section('content')
    <p style="margin:0 0 16px 0;color:#b6c3d4;">Pembayaran sudah diverifikasi dan pesanan ini sudah diteruskan ke provider.</p>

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
        <tr>
            <td class="stack k">ID Transaksi Provider</td>
            <td class="stack stack-val v">{{ $transaction->trx_id ?: '-' }}</td>
        </tr>
        <tr>
            <td class="stack k">Status Provider</td>
            <td class="stack stack-val v">{{ $transaction->status }}</td>
        </tr>
        <tr>
            <td class="stack k">Metode Bayar</td>
            <td class="stack stack-val v">{{ $transaction->payment_method ?: '-' }}</td>
        </tr>
        <tr>
            <td class="stack k">Harga Jual</td>
            <td class="stack stack-val v">Rp{{ number_format($transaction->sell_price, 0, ',', '.') }}</td>
        </tr>
        <tr>
            <td class="stack k">Harga Modal</td>
            <td class="stack stack-val v">Rp{{ number_format($transaction->cost_price, 0, ',', '.') }}</td>
        </tr>
        <tr class="total">
            <td class="stack k" style="color:#ffffff;">Profit</td>
            <td class="stack stack-val v">Rp{{ number_format($transaction->profit, 0, ',', '.') }}</td>
        </tr>
    </table>

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="btn cta-btn" style="margin:22px 0 0 0;">
        <tr>
            <td align="center" style="border-radius:8px;background:#6366f1;">
                <a href="{{ route('transactions.index') }}" target="_blank">Buka Panel Transaksi</a>
            </td>
        </tr>
    </table>
@endsection
